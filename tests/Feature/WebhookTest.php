<?php

namespace Malipopay\Laravel\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Malipopay\Laravel\Events\DisbursementCompleted;
use Malipopay\Laravel\Events\PaymentCompleted;
use Malipopay\Laravel\Events\PaymentFailed;
use Malipopay\Laravel\Events\WebhookReceived;
use Malipopay\Laravel\Models\MalipopayPayment;
use Malipopay\Laravel\Models\MalipopayWebhookEvent;
use Malipopay\Laravel\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The messages are the ones Malipopay really sends, field by field, with
 * made-up values (tests/fixtures/webhooks.jsonl).
 */
class WebhookTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'whsec_test_secret';

    private static function message(string $event, array $changes = []): string
    {
        foreach (file(dirname(__DIR__).'/fixtures/webhooks.jsonl', FILE_IGNORE_NEW_LINES) as $line) {
            if (str_contains($line, "\"event\":\"$event\"")) {
                return $changes ? json_encode($changes + json_decode($line, true)) : $line;
            }
        }
        throw new \LogicException("no message for $event");
    }

    private function deliver(string $body, ?string $signature = null): TestResponse
    {
        return $this->call('POST', '/webhooks/malipopay', [], [], [], [
            'HTTP_X-Malipopay-Signature' => $signature ?? 'sha256='.hash_hmac('sha256', $body, self::SECRET),
            'CONTENT_TYPE' => 'application/json',
        ], $body);
    }

    public static function messages(): array
    {
        return [
            'payment confirmed' => ['payment.confirmed', PaymentCompleted::class, 'ML00001', 'SUCCESSFUL', 'COLLECTION'],
            'payment failed' => ['payment.failed', PaymentFailed::class, 'ML00002', 'FAILED', 'COLLECTION'],
            'payment refunded' => ['payment.refunded', PaymentFailed::class, 'ML00001', 'REFUNDED', 'COLLECTION'],
            'payout approved' => ['payout.approved', null, 'ML00003', 'APPROVED', 'DISBURSEMENT'],
            'payout confirmed' => ['payout.confirmed', DisbursementCompleted::class, 'ML00003', 'SUCCESSFUL', 'DISBURSEMENT'],
            'payout failed' => ['payout.failed', PaymentFailed::class, 'ML00004', 'FAILED', 'DISBURSEMENT'],
        ];
    }

    #[DataProvider('messages')]
    public function test_each_message_updates_the_payment_and_fires_its_event(
        string $name, ?string $expected, string $reference, string $status, string $type
    ): void {
        $fired = [PaymentCompleted::class, PaymentFailed::class, DisbursementCompleted::class];
        Event::fake([...$fired, WebhookReceived::class]);

        $this->deliver(self::message($name))->assertOk();

        Event::assertDispatched(WebhookReceived::class, fn ($e) => $e->type === $name && $e->payload['reference'] === $reference);
        foreach ($fired as $event) {
            $event === $expected
                ? Event::assertDispatchedTimes($event, 1)
                : Event::assertNotDispatched($event);
        }
        $this->assertDatabaseHas('malipopay_payments', [
            'reference' => $reference, 'status' => $status, 'type' => $type, 'phone_number' => '255700000001',
        ]);
        $this->assertDatabaseHas('malipopay_webhook_events', [
            'event_type' => $name, 'reference' => $reference, 'verified' => true, 'processed' => true,
        ]);
    }

    public function test_a_paid_payment_counts_as_completed(): void
    {
        MalipopayPayment::create(['reference' => 'ML00001', 'type' => 'COLLECTION', 'amount' => 45000, 'status' => 'PENDING']);
        $paid = null;
        Event::listen(PaymentCompleted::class, function ($event) use (&$paid) { $paid = $event->payment; });

        $this->deliver(self::message('payment.confirmed'))->assertOk();

        $this->assertTrue($paid->isCompleted());
        $this->assertSame(1, MalipopayPayment::completed()->count());
        $this->assertSame('ORDER-1001', $paid->response['customerReference']);
    }

    public function test_part_of_the_money_is_not_a_completed_payment(): void
    {
        Event::fake([PaymentCompleted::class, WebhookReceived::class]);
        $this->deliver(self::message('payment.confirmed', ['status' => 'PARTIAL', 'amount' => 1000]))->assertOk();
        Event::assertNotDispatched(PaymentCompleted::class);
        Event::assertDispatched(WebhookReceived::class);
        $this->assertTrue(MalipopayPayment::sole()->isPending());

        $this->deliver(self::message('payment.confirmed'))->assertOk();
        Event::assertDispatchedTimes(PaymentCompleted::class, 1);
    }

    public static function amounts(): array
    {
        return [
            'the whole amount' => [45000, true],
            'more than asked' => [50000, true],
            'less than asked' => [44999, false],
            'no amount' => [null, false],
        ];
    }

    /** The status alone is not enough: the money has to cover what this shop asked for. */
    #[DataProvider('amounts')]
    public function test_a_payment_is_completed_only_when_the_money_covers_what_was_asked(?int $received, bool $completed): void
    {
        MalipopayPayment::create([
            'reference' => 'ML00001', 'type' => 'COLLECTION', 'amount' => 45000, 'status' => 'PENDING', 'request' => ['amount' => 45000],
        ]);
        Event::fake([PaymentCompleted::class, WebhookReceived::class]);

        $this->deliver(self::message('payment.confirmed', ['amount' => $received]))->assertOk();

        Event::assertDispatchedTimes(PaymentCompleted::class, $completed ? 1 : 0);
        Event::assertDispatchedTimes(WebhookReceived::class, 1);
        $this->assertSame(45000, MalipopayPayment::sole()->amount);

        // The rest arrives.
        $this->deliver(self::message('payment.confirmed', ['amount' => 45000, 'transactionId' => 'the-rest']))->assertOk();
        Event::assertDispatched(PaymentCompleted::class);
    }

    public function test_the_same_message_twice_fires_once(): void
    {
        Event::fake([PaymentCompleted::class]);
        $this->deliver(self::message('payment.confirmed'))->assertOk();
        $this->deliver(self::message('payment.confirmed', ['timestamp' => '20270101091630']))->assertOk();
        Event::assertDispatchedTimes(PaymentCompleted::class, 1);
    }

    public function test_a_listener_that_fails_gets_the_message_again(): void
    {
        $calls = 0;
        Event::listen(PaymentCompleted::class, function () use (&$calls) {
            if (++$calls === 1) {
                throw new \RuntimeException('the shop database is down');
            }
        });
        $answer = $this->deliver(self::message('payment.confirmed'))->assertStatus(500);
        $this->assertStringNotContainsString('shop database', $answer->getContent());
        $this->deliver(self::message('payment.confirmed'))->assertOk();
        $this->assertSame(2, $calls);
    }

    public function test_an_old_message_does_not_undo_a_paid_payment(): void
    {
        $this->deliver(self::message('payment.confirmed'))->assertOk();
        Event::fake([PaymentFailed::class]);
        $this->deliver(self::message('payment.failed', ['reference' => 'ML00001']))->assertOk();
        $this->deliver(self::message('payment.confirmed', ['status' => 'PARTIAL', 'amount' => 1000]))->assertOk();
        Event::assertNotDispatched(PaymentFailed::class);
        $this->assertTrue(MalipopayPayment::sole()->isCompleted());
    }

    public function test_money_that_goes_back_is_always_told(): void
    {
        $this->deliver(self::message('payment.confirmed'))->assertOk();
        $this->deliver(self::message('payout.confirmed'))->assertOk();
        Event::fake([PaymentFailed::class]);
        $this->deliver(self::message('payment.refunded'))->assertOk();
        $this->deliver(self::message('payout.failed', ['reference' => 'ML00003']))->assertOk();
        Event::assertDispatchedTimes(PaymentFailed::class, 2);
        $this->assertSame(0, MalipopayPayment::completed()->count());
    }

    /**
     * The first try got a 500, the refund arrived, and then the retry comes.
     * Malipopay resends the same bytes, so the time inside is the old one.
     */
    public function test_a_late_confirmation_does_not_complete_a_refunded_payment(): void
    {
        $down = true;
        $completed = 0;
        Event::listen(PaymentCompleted::class, function () use (&$down, &$completed) {
            if ($down) {
                throw new \RuntimeException('the shop database is down');
            }
            $completed++;
        });
        $this->deliver(self::message('payment.confirmed'))->assertStatus(500);
        $this->deliver(self::message('payment.refunded'))->assertOk();
        $down = false;
        $this->deliver(self::message('payment.confirmed'))->assertOk();

        $this->assertSame(0, $completed);
        $this->assertSame('REFUNDED', MalipopayPayment::sole()->status);

        // The same second says nothing about the order, so the refund stays.
        $this->deliver(self::message('payment.confirmed', ['timestamp' => '20270101093000', 'transactionId' => 'x']))->assertOk();
        $this->assertSame(0, $completed);

        // Money that arrives after the refund is a payment.
        $this->deliver(self::message('payment.confirmed', ['timestamp' => '20270101094500', 'transactionId' => 'y']))->assertOk();
        $this->assertSame(1, $completed);
        $this->assertTrue(MalipopayPayment::sole()->isCompleted());
    }

    /** The shop learned of the refund from verify(), so no message told when it was. */
    public function test_a_late_confirmation_does_not_complete_a_payment_that_verify_found_refunded(): void
    {
        MalipopayPayment::create(['reference' => 'ML00001', 'type' => 'COLLECTION', 'amount' => 45000, 'status' => 'REFUNDED', 'response' => []]);
        Event::fake([PaymentCompleted::class]);
        $this->deliver(self::message('payment.confirmed'))->assertOk();
        Event::assertNotDispatched(PaymentCompleted::class);
        $this->assertSame('REFUNDED', MalipopayPayment::sole()->status);
    }

    private static function refund(int $amount, string $time = '20270101093000'): string
    {
        return self::message('payment.refunded', [
            'amount' => $amount, 'timestamp' => $time, 'collections' => [['channel' => 'MOBILE', 'amount' => $amount, 'provider' => 'Vodacom']],
        ]);
    }

    /** `amount` is what went back, and that can be a part. The order is still paid. */
    public function test_a_part_refund_leaves_the_payment_completed(): void
    {
        $this->deliver(self::message('payment.confirmed'))->assertOk();
        Event::fake([PaymentFailed::class, WebhookReceived::class]);
        $this->deliver(self::refund(2000))->assertOk();

        Event::assertNotDispatched(PaymentFailed::class);
        Event::assertDispatched(WebhookReceived::class, fn ($e) => $e->type === 'payment.refunded' && $e->payload['amount'] === 2000);
        $payment = MalipopayPayment::sole();
        $this->assertSame('SUCCESSFUL', $payment->status);
        $this->assertSame(45000, $payment->response['amount']);
        $this->assertSame(2000, $payment->response['refund']['amount']);
    }

    public function test_a_refund_of_everything_that_was_paid_is_told(): void
    {
        // More was paid than asked. Sending back the surplus is a part, sending back everything is not.
        MalipopayPayment::create([
            'reference' => 'ML00001', 'type' => 'COLLECTION', 'amount' => 45000, 'status' => 'PENDING', 'request' => ['amount' => 45000],
        ]);
        $this->deliver(self::message('payment.confirmed', ['amount' => 50000]))->assertOk();
        Event::fake([PaymentFailed::class]);

        $this->deliver(self::refund(45000))->assertOk();
        Event::assertNotDispatched(PaymentFailed::class);
        $this->assertTrue(MalipopayPayment::sole()->isCompleted());

        $this->deliver(self::refund(50000, '20270101094000'))->assertOk();
        Event::assertDispatchedTimes(PaymentFailed::class, 1);
        $this->assertSame('REFUNDED', MalipopayPayment::sole()->status);
        $this->assertSame(50000, MalipopayPayment::sole()->response['refund']['amount']);

        // The first one again, late: everything is still back.
        $this->deliver(self::refund(45000, '20270101093100'))->assertOk();
        $this->assertSame('REFUNDED', MalipopayPayment::sole()->status);
    }

    public function test_part_of_the_money_that_all_goes_back_is_a_whole_refund(): void
    {
        MalipopayPayment::create([
            'reference' => 'ML00001', 'type' => 'COLLECTION', 'amount' => 45000, 'status' => 'PENDING', 'request' => ['amount' => 45000],
        ]);
        $this->deliver(self::message('payment.confirmed', ['amount' => 20000, 'status' => 'PARTIAL']))->assertOk();
        Event::fake([PaymentFailed::class]);
        $this->deliver(self::refund(20000))->assertOk();
        Event::assertDispatchedTimes(PaymentFailed::class, 1);
        $this->assertSame('REFUNDED', MalipopayPayment::sole()->status);
    }

    /** The first try got a 500. The part refund must not make the shop miss that the order is paid. */
    public function test_a_late_confirmation_after_a_part_refund_still_completes_the_payment(): void
    {
        $down = true;
        $completed = 0;
        Event::listen(PaymentCompleted::class, function () use (&$down, &$completed) {
            if ($down) {
                throw new \RuntimeException('the shop database is down');
            }
            $completed++;
        });
        $this->deliver(self::message('payment.confirmed'))->assertStatus(500);
        $this->deliver(self::refund(2000))->assertOk();
        $down = false;
        $this->deliver(self::message('payment.confirmed'))->assertOk();
        $this->deliver(self::message('payment.confirmed'))->assertOk();

        $this->assertSame(1, $completed);
        $this->assertTrue(MalipopayPayment::sole()->isCompleted());
        $this->assertSame(2000, MalipopayPayment::sole()->response['refund']['amount']);
    }

    /** The confirmation never got here, so the asked amount has to tell a part from the whole. */
    public function test_a_part_refund_that_comes_before_the_confirmation_fails_nothing(): void
    {
        MalipopayPayment::create([
            'reference' => 'ML00001', 'type' => 'COLLECTION', 'amount' => 45000, 'status' => 'PENDING', 'request' => ['amount' => 45000],
        ]);
        Event::fake([PaymentCompleted::class, PaymentFailed::class]);
        $this->deliver(self::refund(2000))->assertOk();
        Event::assertNotDispatched(PaymentFailed::class);
        Event::assertNotDispatched(PaymentCompleted::class);

        $this->deliver(self::message('payment.confirmed'))->assertOk();
        Event::assertDispatchedTimes(PaymentCompleted::class, 1);
        $this->assertTrue(MalipopayPayment::sole()->isCompleted());
    }

    public function test_a_late_payout_message_does_not_undo_a_newer_one(): void
    {
        $this->deliver(self::message('payout.confirmed'))->assertOk();
        Event::fake([PaymentFailed::class]);
        $this->deliver(self::message('payout.failed', ['reference' => 'ML00003', 'timestamp' => '20270101095900']))->assertOk();
        $this->deliver(self::message('payout.approved'))->assertOk();
        $this->deliver(self::message('payout.approved', ['timestamp' => '20270101100030']))->assertOk();
        Event::assertNotDispatched(PaymentFailed::class);
        $this->assertSame('SUCCESSFUL', MalipopayPayment::sole()->status);
    }

    /** A first try that failed can be followed by one that paid. */
    public function test_a_payout_that_was_paid_after_a_failure_is_told(): void
    {
        Event::fake([DisbursementCompleted::class]);
        $this->deliver(self::message('payout.failed', ['reference' => 'ML00003', 'timestamp' => '20270101095900']))->assertOk();
        $this->deliver(self::message('payout.confirmed'))->assertOk();
        Event::assertDispatchedTimes(DisbursementCompleted::class, 1);
    }

    /** `amount` is the total so far, so two parts of 5,000 say 5,000 and then 10,000. */
    public function test_two_equal_parts_are_two_messages(): void
    {
        MalipopayPayment::create([
            'reference' => 'ML00001', 'type' => 'COLLECTION', 'amount' => 10000, 'status' => 'PENDING', 'request' => ['amount' => 10000],
        ]);
        Event::fake([PaymentCompleted::class, WebhookReceived::class]);
        $part = fn (int $total, string $status, string $receipt, string $time) => self::message('payment.confirmed', [
            'amount' => $total, 'status' => $status, 'transactionId' => $receipt, 'timestamp' => $time,
            'collections' => [['channel' => 'MOBILE', 'amount' => $total, 'provider' => 'Vodacom']],
        ]);
        $this->deliver($part(5000, 'PARTIAL', 'MP270101000011', '20270101091530'))->assertOk();
        Event::assertNotDispatched(PaymentCompleted::class);
        $this->deliver($part(10000, 'SUCCESSFUL', 'MP270101000012', '20270101091545'))->assertOk();
        Event::assertDispatchedTimes(WebhookReceived::class, 2);
        Event::assertDispatchedTimes(PaymentCompleted::class, 1);
    }

    /** The second copy arrives while the first is still being handled. */
    public function test_two_copies_at_the_same_moment_fire_once(): void
    {
        $fired = 0;
        $second = null;
        Event::listen(PaymentCompleted::class, function () use (&$fired, &$second) {
            if (++$fired === 1) {
                $second = $this->deliver(self::message('payment.confirmed'));
            }
        });
        $this->deliver(self::message('payment.confirmed'))->assertOk();

        $this->assertSame(1, $fired);
        // Not a 2xx: if the first copy dies half way, Malipopay still sends the message again.
        $second->assertStatus(503);
        $this->deliver(self::message('payment.confirmed'))->assertOk();
        $this->assertSame(1, $fired);
    }

    public function test_every_status_malipopay_sends_for_money_that_did_not_stay_is_closed(): void
    {
        foreach (['REFUND', 'USER_REJECTED'] as $status) {
            $this->assertTrue((new MalipopayPayment(['status' => $status]))->isFailed(), $status);
        }
    }

    public function test_an_event_the_package_does_not_know_reaches_the_merchant(): void
    {
        Event::fake([WebhookReceived::class]);
        $this->deliver(self::message('payment.confirmed', ['event' => 'sms.something_new']))->assertOk();
        Event::assertDispatched(WebhookReceived::class, fn ($e) => $e->type === 'sms.something_new');
        $this->assertSame(0, MalipopayPayment::count());
    }

    public function test_a_changed_body_and_a_wrong_secret_are_refused(): void
    {
        Event::fake();
        $body = self::message('payment.confirmed');
        $good = 'sha256='.hash_hmac('sha256', $body, self::SECRET);
        $this->deliver(str_replace('45000', '99000', $body), $good)->assertStatus(400);
        $this->deliver($body, 'sha256='.hash_hmac('sha256', $body, 'another_secret'))->assertStatus(400);
        $this->deliver($body, '')->assertStatus(400);
        Event::assertNotDispatched(WebhookReceived::class);
        $this->assertSame(0, MalipopayPayment::count());
        $this->assertSame(0, MalipopayWebhookEvent::where('verified', true)->count());
    }
}
