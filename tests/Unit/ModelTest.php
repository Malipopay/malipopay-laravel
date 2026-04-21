<?php

namespace Malipopay\Laravel\Tests\Unit;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Malipopay\Laravel\Models\MalipopayPayment;
use Malipopay\Laravel\Tests\TestCase;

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

    public function test_isFailed_returns_true_for_failed_reversed_cancelled(): void
    {
        foreach (['FAILED', 'REVERSED', 'CANCELLED'] as $status) {
            $p = new MalipopayPayment(['status' => $status]);
            $this->assertTrue($p->isFailed(), "Expected isFailed to be true for status $status");
        }

        $p = new MalipopayPayment(['status' => 'COMPLETED']);
        $this->assertFalse($p->isFailed());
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
