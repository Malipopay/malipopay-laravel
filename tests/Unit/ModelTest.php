<?php

namespace Malipopay\Laravel\Tests\Unit;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Malipopay\Laravel\Models\MalipopayPayment;
use Malipopay\Laravel\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class ModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_create_payment(): void
    {
        $p = MalipopayPayment::create([
            'reference' => 'PAY-123',
            'type' => 'COLLECTION',
            'amount' => 10000,
            'currency' => 'TZS',
            'phone_number' => '255712345678',
            'description' => 'Test',
            'status' => 'PENDING',
        ]);

        $this->assertTrue($p->isPending());
        $this->assertFalse($p->isCompleted());
    }

    public function test_status_scopes(): void
    {
        MalipopayPayment::create([
            'reference' => 'PAY-1', 'type' => 'COLLECTION', 'amount' => 100,
            'status' => 'PENDING',
        ]);
        MalipopayPayment::create([
            'reference' => 'PAY-2', 'type' => 'COLLECTION', 'amount' => 200,
            'status' => 'COMPLETED',
        ]);

        $this->assertSame(1, MalipopayPayment::pending()->count());
        $this->assertSame(1, MalipopayPayment::completed()->count());
    }

    public static function statuses(): array
    {
        return [
            'completed' => [['SUCCESSFUL', 'PAID', 'COMPLETED'], 'isCompleted', 'completed'],
            'failed' => [['FAILED', 'REJECTED', 'CUSTOMER_REJECTED', 'CANCELLED', 'EXPIRED', 'REFUNDED', 'REVERSED'], 'isFailed', null],
            'pending' => [['PENDING', 'PROCESSING', 'PROCESSED', 'APPROVED', 'AWAITING_APPROVAL', 'PARTIAL', 'SOMETHING_NEW'], 'isPending', 'pending'],
        ];
    }

    #[DataProvider('statuses')]
    public function test_every_status_of_malipopay_is_understood(array $statuses, string $check, ?string $scope): void
    {
        foreach ($statuses as $i => $status) {
            $p = MalipopayPayment::create(['reference' => "PAY-$i", 'type' => 'COLLECTION', 'amount' => 100, 'status' => $status]);
            foreach (['isCompleted', 'isFailed', 'isPending'] as $question) {
                $this->assertSame($question === $check, $p->$question(), "$question for $status");
            }
        }
        foreach (['completed', 'pending'] as $name) {
            $this->assertSame($name === $scope ? count($statuses) : 0, MalipopayPayment::$name()->count(), $name);
        }
    }

    public function test_request_and_response_are_cast_to_array(): void
    {
        $p = MalipopayPayment::create([
            'reference' => 'PAY-X',
            'type' => 'COLLECTION',
            'amount' => 100,
            'status' => 'PENDING',
            'request' => ['amount' => 100, 'phone' => '255712345678'],
            'response' => ['status' => 'PENDING'],
        ]);

        $p = $p->fresh();
        $this->assertIsArray($p->request);
        $this->assertIsArray($p->response);
        $this->assertSame(100, $p->request['amount']);
    }
}
