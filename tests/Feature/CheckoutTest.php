<?php

namespace Malipopay\Laravel\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Malipopay\Exceptions\AuthenticationException;
use Malipopay\Exceptions\MalipopayException;
use Malipopay\Exceptions\PermissionException;
use Malipopay\Laravel\Blade\Directives;
use Malipopay\Laravel\Facades\Malipopay;
use Malipopay\Laravel\Models\MalipopayPayment;
use Malipopay\Laravel\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The checkout button. Every request that reaches Malipopay puts a payment
 * prompt on the customer's phone, so what counts is how many arrive, and with
 * which amount.
 */
class CheckoutTest extends TestCase
{
    use RefreshDatabase;

    private static string $dir;

    private static int $port;

    /** @var resource */
    private static $server;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$dir = sys_get_temp_dir().'/malipopay-'.bin2hex(random_bytes(4));
        mkdir(self::$dir);
        $free = stream_socket_server('tcp://127.0.0.1:0');
        self::$port = (int) substr(strrchr(stream_socket_get_name($free, false), ':'), 1);
        fclose($free);
        self::$server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:'.self::$port, dirname(__DIR__).'/Support/server.php'],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes, null, ['STUB_DIR' => self::$dir] + getenv()
        );
        for ($i = 0; $i < 100 && ! @fsockopen('127.0.0.1', self::$port); $i++) {
            usleep(50000);
        }
    }

    public static function tearDownAfterClass(): void
    {
        proc_terminate(self::$server);
        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        parent::setUp();
        file_put_contents(self::$dir.'/seen', '');
        $this->malipopayAnswers(200);
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('malipopay.base_url', 'http://127.0.0.1:'.self::$port);
        $app['config']->set('malipopay.retries', 2);
    }

    private function malipopayAnswers(int $status, string $payment = 'PENDING'): void
    {
        file_put_contents(self::$dir.'/answer', "$status $payment");
    }

    /** What reached Malipopay. */
    private function seen(): array
    {
        return array_map(fn ($line) => json_decode($line, true), file(self::$dir.'/seen'));
    }

    private function button(array $params = []): string
    {
        return Blade::render('@malipopayCheckout($params)', ['params' => $params + [
            'amount' => 45000, 'phone' => '255700000001', 'description' => 'Order 1001', 'reference' => 'ORDER-1001',
        ]]);
    }

    private function order(string $html): string
    {
        $this->assertSame(1, preg_match('/data-order="([^"]+)"/', $html, $found), 'the button carries no signed order');

        return $found[1];
    }

    public function test_the_amount_comes_from_the_server(): void
    {
        $this->postJson('/malipopay/checkout', ['order' => $this->order($this->button())])
            ->assertOk()->assertJson(['link' => 'https://example.test/abc', 'reference' => 'ML00001']);

        $this->assertSame([[
            'call' => 'POST /api/v1/payment/link',
            'body' => ['amount' => 45000, 'phoneNumber' => '255700000001', 'description' => 'Order 1001', 'reference' => 'ORDER-1001'],
        ]], $this->seen());
        $this->assertDatabaseHas('malipopay_payments', ['reference' => 'ML00001', 'amount' => 45000, 'status' => 'PENDING']);
    }

    public function test_an_amount_changed_in_the_request_is_refused(): void
    {
        $order = $this->order($this->button());

        $this->postJson('/malipopay/checkout', ['order' => $order, 'amount' => 100])->assertStatus(422);

        $forged = base64_encode(json_encode(['amount' => 100, 'phone' => '255700000001', 'id' => 'x']));
        $changed = json_decode(base64_decode($order), true);
        $changed['value'] = base64_encode(strrev(base64_decode($changed['value'])));
        foreach ([$forged, base64_encode(json_encode($changed)), '', null, ['a']] as $bad) {
            $this->postJson('/malipopay/checkout', ['order' => $bad])->assertStatus(422);
        }
        $this->postJson('/malipopay/checkout', ['amount' => 100, 'phoneNumber' => '255700000001'])->assertStatus(422);

        $this->assertSame([], $this->seen());
    }

    public function test_the_page_does_not_hold_the_amount_as_something_to_send(): void
    {
        $this->assertStringNotContainsString('data-amount', $this->button());
    }

    public function test_an_old_page_cannot_be_used_a_day_later(): void
    {
        $order = $this->order($this->button());
        $this->travel(25)->hours();
        $this->postJson('/malipopay/checkout', ['order' => $order])->assertStatus(422);
        $this->assertSame([], $this->seen());
    }

    public function test_the_same_button_makes_one_payment(): void
    {
        $order = $this->order($this->button());
        $this->postJson('/malipopay/checkout', ['order' => $order])->assertOk();
        $this->postJson('/malipopay/checkout', ['order' => $order])
            ->assertOk()->assertJson(['link' => 'https://example.test/abc', 'reference' => 'ML00001']);
        $this->assertCount(1, $this->seen());
    }

    public function test_an_unclear_answer_is_not_sent_again(): void
    {
        $order = $this->order($this->button());
        $this->malipopayAnswers(504);
        $this->postJson('/malipopay/checkout', ['order' => $order])->assertStatus(202);
        $this->malipopayAnswers(200);
        $this->postJson('/malipopay/checkout', ['order' => $order])->assertStatus(202);
        $this->assertCount(1, $this->seen());
    }

    /** 408: it may still have arrived. 409: it can mean that the payment exists. */
    #[DataProvider('unclearAnswers')]
    public function test_a_4xx_that_does_not_say_no_is_not_sent_again(int $status): void
    {
        $order = $this->order($this->button());
        $this->malipopayAnswers($status);
        $this->postJson('/malipopay/checkout', ['order' => $order])->assertStatus(202);
        $this->malipopayAnswers(200);
        $this->postJson('/malipopay/checkout', ['order' => $order])->assertStatus(202);
        $this->assertCount(1, $this->seen());
    }

    public static function unclearAnswers(): array
    {
        return [[402], [408], [409], [425], [499]];
    }

    #[DataProvider('clearRefusals')]
    public function test_after_a_clear_refusal_the_customer_can_try_again(int $status): void
    {
        $order = $this->order($this->button());
        $this->malipopayAnswers($status);
        $this->postJson('/malipopay/checkout', ['order' => $order])->assertStatus(502);
        $this->malipopayAnswers(200);
        $this->postJson('/malipopay/checkout', ['order' => $order])->assertOk();
        $this->assertCount(2, $this->seen());
    }

    public function test_one_click_sends_one_request(): void
    {
        if (! trim((string) shell_exec('command -v node'))) {
            $this->markTestSkipped('needs Node to run the page script');
        }

        // Two buttons on one page, and an impatient customer.
        $html = $this->button().$this->button(['reference' => 'ORDER-1002']);
        preg_match_all('#<script>(.*?)</script>#s', $html, $scripts);
        preg_match_all('#<button[^>]*>#', $html, $buttons);
        $page = ['clicks' => 2, 'scripts' => $scripts[1], 'buttons' => array_map(function ($tag) {
            preg_match_all('/data-(\w+)="([^"]*)"/', $tag, $data);

            return array_combine($data[1], array_map('html_entity_decode', $data[2]));
        }, $buttons[0])];
        $this->assertCount(2, $page['buttons']);

        $node = proc_open(['node', dirname(__DIR__).'/Support/click.mjs'], [['pipe', 'r'], ['pipe', 'w']], $pipes);
        fwrite($pipes[0], json_encode($page));
        fclose($pipes[0]);
        $sent = json_decode(stream_get_contents($pipes[1]), true);

        $this->assertCount(1, $sent);
        $this->assertSame(['order' => $this->order($html)], $sent[0]['body']);
        $this->assertStringEndsWith('/malipopay/checkout', $sent[0]['url']);
    }

    public static function clearRefusals(): array
    {
        return [[400], [401], [403], [404], [422], [429]];
    }

    /** A price that PHP would quietly cut: (int) "10,000" is 10. */
    #[DataProvider('notAmounts')]
    public function test_an_amount_that_is_not_a_whole_number_is_a_mistake_in_the_page(mixed $amount): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('amount');
        Directives::checkoutButton(['amount' => $amount, 'phone' => '255700000001']);
    }

    public static function notAmounts(): array
    {
        return array_map(fn ($amount) => [$amount], [
            'with a comma' => '10,000', 'with a space' => '10 000', 'with cents' => '1500.75', 'with empty cents' => '1500.00',
            'half a shilling' => 1500.5, 'a word' => 'free', 'a unit' => '1500 TZS', 'an exponent' => '1e3', 'hexadecimal' => '0x10',
            'empty' => '', 'nothing' => null, 'true' => true, 'a list' => [1500], 'zero' => 0, 'zero as text' => '0',
            'below zero' => -1500, 'below zero as text' => '-1500', 'endless' => INF, 'not a number' => NAN,
            'too large' => '99999999999999999999', 'too large a float' => 1e20,
        ]);
    }

    #[DataProvider('wholeAmounts')]
    public function test_a_whole_amount_is_charged_as_it_is_written(mixed $amount): void
    {
        $html = Directives::checkoutButton(['amount' => $amount, 'phone' => '255700000001']);
        $this->assertStringContainsString('Pay 1500 TZS', $html);
        $this->postJson('/malipopay/checkout', ['order' => $this->order($html)])->assertOk();
        $this->assertSame(1500, $this->seen()[0]['body']['amount']);
    }

    public static function wholeAmounts(): array
    {
        return [[1500], [1500.0], ['1500']];
    }

    /** A payment link is always in TZS. "Pay 10 USD" would charge 10 shillings. */
    public function test_another_currency_is_a_mistake_in_the_page(): void
    {
        $this->assertStringContainsString('Pay 45000 TZS', $this->button(['currency' => 'TZS']));
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('TZS');
        Directives::checkoutButton(['amount' => 10, 'currency' => 'USD']);
    }

    public function test_a_payment_waits_as_long_as_the_sdk_says(): void
    {
        // A number here would apply to payments too, and 30 seconds is too short for them.
        $this->assertNull((require dirname(__DIR__, 2).'/config/malipopay.php')['timeout']);
        $http = (new \ReflectionProperty(\Malipopay\Malipopay::class, 'http'))->getValue(app('malipopay'));
        $this->assertNull((new \ReflectionProperty($http, 'timeout'))->getValue($http));
    }

    public function test_the_payment_is_still_listed_with_its_link(): void
    {
        $this->postJson('/malipopay/checkout', ['order' => $this->order($this->button())]);
        $payment = MalipopayPayment::sole();
        $this->assertSame('https://example.test/abc', $payment->link);
        $this->assertTrue($payment->isPending());
    }

    /** Asking Malipopay must not make an old message look new. */
    public function test_verify_keeps_the_time_of_the_last_message(): void
    {
        MalipopayPayment::create([
            'reference' => 'ML00001', 'type' => 'LINK', 'amount' => 45000, 'status' => 'SUCCESSFUL', 'response' => ['timestamp' => '20270101091530'],
        ]);
        $this->assertSame('20270101091530', Malipopay::verify('ML00001')->fresh()->response['timestamp']);
    }

    /** Malipopay's own status stays "paid" after a refund, so asking must not bring the payment back. */
    public function test_verify_remembers_a_refund(): void
    {
        $refund = ['amount' => 2000, 'timestamp' => '20270101093000'];
        MalipopayPayment::create([
            'reference' => 'ML00001', 'type' => 'LINK', 'amount' => 45000, 'status' => 'SUCCESSFUL', 'response' => ['refund' => $refund],
        ]);
        $this->assertSame($refund, Malipopay::verify('ML00001')->fresh()->response['refund']);

        $this->malipopayAnswers(200, 'PAID');
        $this->assertTrue(Malipopay::verify('ML00001')->fresh()->isCompleted());
        MalipopayPayment::sole()->update(['status' => 'REFUNDED']);
        $this->assertSame('REFUNDED', Malipopay::verify('ML00001')->fresh()->status);
    }

    /** An API key cannot send money out yet. The answer says so, instead of "Unauthorized". */
    #[DataProvider('refusals')]
    public function test_a_payout_that_is_refused_says_why(int $status, string $exception): void
    {
        $this->malipopayAnswers($status);
        try {
            Malipopay::disburse(['description' => 'Salary', 'amount' => 50000, 'phoneNumber' => '255700000001']);
            $this->fail('the payout was not refused');
        } catch (MalipopayException $e) {
            $this->assertInstanceOf($exception, $e);
            $this->assertSame($status, $e->getStatusCode());
            $this->assertStringContainsString('not open to API keys yet', $e->getMessage());
        }
        $this->assertSame(0, MalipopayPayment::count());
        $this->assertCount(1, $this->seen());
    }

    public static function refusals(): array
    {
        return [[401, AuthenticationException::class], [403, PermissionException::class]];
    }
}
