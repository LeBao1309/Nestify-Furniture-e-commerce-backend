<?php

declare(strict_types=1);

namespace Tests\Feature\Payment;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionMethod;
use Tests\TestCase;

class PaymentTransactionInsertRaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_recorders_for_the_same_gateway_transaction_converge_without_an_exception(): void
    {
        $order = Order::factory()->create(['status' => OrderStatus::PendingPayment]);
        $data = [
            'transaction_reference' => 'payos-race-transaction',
            'order_code' => $order->id,
            'payment_link_id' => 'plink-race',
            'order_id' => $order->id,
            'status' => 'success',
            'amount' => (string) $order->total,
        ];

        // Invoke the shared webhook/reconcile recorder twice to model two requests
        // that observed the same PayOS transaction. The database unique key is the
        // final arbiter; firstOrCreate makes the losing recorder a safe no-op.
        $recordTransaction = new ReflectionMethod(PaymentService::class, 'recordTransaction');
        $service = app(PaymentService::class);

        $firstEventOrder = $recordTransaction->invoke($service, 'payos', $data, ['request' => 'A']);
        $secondEventOrder = $recordTransaction->invoke($service, 'payos', $data, ['request' => 'B']);

        $this->assertNotNull($firstEventOrder);
        $this->assertNull($secondEventOrder);
        $this->assertSame(1, Payment::where('gateway_transaction_id', $data['transaction_reference'])->count());
        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
    }
}
