<?php

declare(strict_types=1);

namespace Tests\Feature\Concurrency;

use App\Actions\ConsumeVoucher;
use App\Actions\CommitInventory;
use App\Actions\ReleaseVoucher;
use App\DTOs\OrderCreateDTO;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\FlashSaleUnavailableException;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\RefundConflictException;
use App\Exceptions\VoucherNotApplicableException;
use App\Models\Address;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\Voucher;
use App\Services\CartService;
use App\Services\OrderService;
use App\Services\RefundService;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;
use Throwable;

#[Group('postgres-concurrency')]
class CommerceConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Requires PostgreSQL row locks.');
        }

        if (! function_exists('pcntl_fork')) {
            $this->markTestSkipped('Requires the pcntl extension.');
        }

        // This group owns a disposable PostgreSQL database. Keeping migration
        // setup here (after the driver gate) prevents SQLite's default suite from
        // invoking PostgreSQL-only migration rollback paths before the skip.
        $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();
    }

    public function test_parallel_cart_adds_cannot_exceed_available_stock(): void
    {
        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create([
            'stock_quantity' => 6,
            'reserved_quantity' => 0,
        ]);
        $cart = Cart::create(['user_id' => $user->id]);
        $cart->items()->create([
            'variant_id' => $variant->id,
            'quantity' => 4,
            'unit_price_snapshot' => $variant->price,
        ]);

        $statuses = $this->runInParallel(2, function (int $_worker) use ($user, $variant): int {
            try {
                app(CartService::class)->addItem(
                    User::query()->findOrFail($user->id),
                    $variant->id,
                    2,
                );

                return 0;
            } catch (InsufficientStockException) {
                return 2;
            }
        });

        sort($statuses);

        $this->assertSame([0, 2], $statuses);
        $this->assertDatabaseHas('cart_items', [
            'cart_id' => $cart->id,
            'variant_id' => $variant->id,
            'quantity' => 6,
        ]);
    }

    public function test_parallel_order_cancellations_emit_one_audit_effect(): void
    {
        $user = User::factory()->verified()->create();
        $order = Order::factory()->create([
            'user_id' => $user->id,
            'status' => OrderStatus::PendingPayment,
        ]);

        $statuses = $this->runInParallel(2, function (int $_worker) use ($user, $order): int {
            app(OrderService::class)->cancel(
                $order->id,
                User::query()->findOrFail($user->id),
                'Concurrent retry',
            );

            return 0;
        });

        $this->assertSame([0, 0], $statuses);
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => OrderStatus::Cancelled->value,
        ]);
        $this->assertSame(
            1,
            DB::table('audit_logs')
                ->where('action', 'order.cancel')
                ->where('entity_id', $order->id)
                ->count(),
        );
    }

    public function test_parallel_checkouts_for_last_flash_sale_slot_leave_one_clean_winner(): void
    {
        $variant = ProductVariant::factory()->create([
            'price' => 1000000,
            'sale_price' => 700000,
            'sale_starts_at' => now()->subMinute(),
            'sale_ends_at' => now()->addHour(),
            'flash_sale_enabled' => true,
            'flash_sale_stock' => 1,
            'flash_sale_reserved_quantity' => 0,
            'flash_sale_limit_per_order' => 1,
            'stock_quantity' => 5,
            'reserved_quantity' => 0,
        ]);
        $attempts = collect(range(1, 2))->map(function (int $worker) use ($variant): array {
            $user = User::factory()->verified()->create();
            $address = Address::factory()->create(['user_id' => $user->id]);
            $cart = Cart::create(['user_id' => $user->id]);
            CartItem::create([
                'cart_id' => $cart->id,
                'variant_id' => $variant->id,
                'quantity' => 1,
                'unit_price_snapshot' => $variant->sale_price,
            ]);

            return ['user_id' => $user->id, 'address_id' => $address->id, 'key' => "flash-worker-{$worker}"];
        })->values()->all();

        $statuses = $this->runInParallel(2, function (int $worker) use ($attempts): int {
            $attempt = $attempts[$worker];

            try {
                app(OrderService::class)->create(
                    new OrderCreateDTO(
                        addressId: $attempt['address_id'],
                        voucherCode: null,
                        source: 'cart',
                        paymentMethod: 'cod',
                        idempotencyKey: $attempt['key'],
                    ),
                    User::query()->findOrFail($attempt['user_id']),
                );

                return 0;
            } catch (FlashSaleUnavailableException) {
                return 2;
            }
        });

        sort($statuses);
        $this->assertSame([0, 2], $statuses);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('flash_sale_allocations', 1);
        $this->assertDatabaseCount('cart_items', 1);
        $this->assertDatabaseHas('flash_sale_allocations', [
            'variant_id' => $variant->id,
            'quantity' => 1,
            'status' => 'allocated',
        ]);
        $this->assertDatabaseHas('product_variants', [
            'id' => $variant->id,
            'flash_sale_reserved_quantity' => 1,
            'reserved_quantity' => 1,
        ]);
    }

    public function test_parallel_refunds_cannot_reserve_more_than_paid_amount(): void
    {
        $actor = User::factory()->create();
        $order = Order::factory()->create(['status' => OrderStatus::PendingConfirmation, 'payment_method' => 'payos', 'total' => '100000.00']);
        Payment::create([
            'order_id' => $order->id, 'gateway' => 'payos', 'gateway_transaction_id' => 'pg-refund-race',
            'status' => PaymentStatus::Paid, 'amount' => '100000.00', 'paid_amount' => '100000.00', 'paid_at' => now(),
        ]);

        $statuses = $this->runInParallel(2, function (int $worker) use ($actor, $order): int {
            try {
                app(RefundService::class)->requestDirect(
                    Order::findOrFail($order->id), '100000.00', 'Concurrent refund', "refund-race-worker-{$worker}", User::findOrFail($actor->id),
                );

                return 0;
            } catch (RefundConflictException) {
                return 2;
            }
        });

        sort($statuses);
        $this->assertSame([0, 2], $statuses);
        $this->assertDatabaseCount('refunds', 1);
        $this->assertSame('100000.00', (string) DB::table('refunds')->sum('amount'));
    }

    public function test_refund_capacity_serializes_sixty_plus_sixty_and_allows_forty_plus_sixty(): void
    {
        foreach ([[60000, 60000, [0, 2]], [40000, 60000, [0, 0]]] as [$first, $second, $expected]) {
            $order = Order::factory()->create(['status' => OrderStatus::PendingConfirmation, 'total' => '100000.00']);
            $payment = Payment::create([
                'order_id' => $order->id, 'gateway' => 'payos', 'status' => PaymentStatus::Paid,
                'amount' => '100000.00', 'paid_amount' => '100000.00',
            ]);
            $amounts = [$first, $second];

            $statuses = $this->runInParallel(2, function (int $worker) use ($order, $payment, $amounts): int {
                try {
                    DB::transaction(function () use ($worker, $order, $payment, $amounts): void {
                        $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
                        $lockedPayment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
                        $method = new \ReflectionMethod(RefundService::class, 'reserveRefund');
                        $method->invoke(app(RefundService::class), $lockedOrder, $lockedPayment, (string) $amounts[$worker], 'capacity race', "capacity-{$order->id}-{$worker}", null, 'return');
                    }, 3);
                    return 0;
                } catch (RefundConflictException) {
                    return 2;
                }
            });

            sort($statuses);
            sort($expected);
            $this->assertSame($expected, $statuses);
            $this->assertLessThanOrEqual(100000, (int) DB::table('refunds')->where('payment_id', $payment->id)->sum('amount'));
        }
    }

    public function test_parallel_distinct_orders_cannot_exceed_per_user_voucher_quota(): void
    {
        $user = User::factory()->create();
        $voucher = Voucher::factory()->create(['max_usage_per_user' => 1, 'max_usage_total' => 100, 'current_usage' => 0]);
        $orders = Order::factory()->count(2)->create(['user_id' => $user->id]);

        $statuses = $this->runInParallel(2, function (int $worker) use ($user, $voucher, $orders): int {
            try {
                DB::transaction(fn () => app(ConsumeVoucher::class)->execute($voucher->id, $user->id, $orders[$worker]->id));

                return 0;
            } catch (VoucherNotApplicableException) {
                return 2;
            }
        });

        sort($statuses);
        $this->assertSame([0, 2], $statuses);
        $this->assertDatabaseCount('voucher_usages', 1);
        $this->assertDatabaseHas('voucher_user_counters', ['voucher_id' => $voucher->id, 'user_id' => $user->id, 'used_count' => 1]);
        $this->assertSame(1, $voucher->fresh()->current_usage);
    }

    public function test_parallel_duplicate_stock_commit_is_an_idempotent_success(): void
    {
        $variant = ProductVariant::factory()->create(['stock_quantity' => 5, 'reserved_quantity' => 2]);

        $statuses = $this->runInParallel(2, function () use ($variant): int {
            app(CommitInventory::class)->execute($variant->id, 2, 'commit:duplicate:'.$variant->id);
            return 0;
        });

        $this->assertSame([0, 0], $statuses);
        $this->assertDatabaseHas('product_variants', ['id' => $variant->id, 'stock_quantity' => 3, 'reserved_quantity' => 0]);
        $this->assertSame(1, DB::table('stock_movements')->where('idempotency_key', 'commit:duplicate:'.$variant->id)->count());
    }

    public function test_voucher_consume_and_release_use_one_lock_order_and_converge(): void
    {
        $user = User::factory()->create();
        $voucher = Voucher::factory()->create(['max_usage_per_user' => 2, 'max_usage_total' => 10, 'current_usage' => 1]);
        $oldOrder = Order::factory()->create(['user_id' => $user->id, 'voucher_id' => $voucher->id]);
        $newOrder = Order::factory()->create(['user_id' => $user->id]);
        DB::table('voucher_user_counters')->insert(['voucher_id' => $voucher->id, 'user_id' => $user->id, 'used_count' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('voucher_usages')->insert(['voucher_id' => $voucher->id, 'user_id' => $user->id, 'order_id' => $oldOrder->id, 'created_at' => now(), 'updated_at' => now()]);

        $statuses = $this->runInParallel(2, function (int $worker) use ($voucher, $user, $oldOrder, $newOrder): int {
            DB::transaction(function () use ($worker, $voucher, $user, $oldOrder, $newOrder): void {
                if ($worker === 0) app(ConsumeVoucher::class)->execute($voucher->id, $user->id, $newOrder->id);
                else app(ReleaseVoucher::class)->execute($voucher->id, $oldOrder->id);
            }, 3);
            return 0;
        });

        $this->assertSame([0, 0], $statuses);
        $this->assertDatabaseHas('voucher_user_counters', ['voucher_id' => $voucher->id, 'user_id' => $user->id, 'used_count' => 1]);
        $this->assertSame(1, $voucher->fresh()->current_usage);
        $this->assertDatabaseHas('voucher_usages', ['order_id' => $newOrder->id]);
        $this->assertDatabaseMissing('voucher_usages', ['order_id' => $oldOrder->id]);
    }

    /**
     * @param  callable(int): int  $operation
     * @return list<int>
     */
    private function runInParallel(int $workers, callable $operation): array
    {
        [$parentSocket, $childSocket] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        $pids = [];

        DB::disconnect();

        for ($worker = 0; $worker < $workers; $worker++) {
            $pid = pcntl_fork();

            if ($pid === -1) {
                $this->fail('Unable to fork concurrency test worker.');
            }

            if ($pid === 0) {
                fclose($parentSocket);
                fread($childSocket, 1);
                DB::purge();

                try {
                    exit($operation($worker));
                } catch (Throwable $exception) {
                    fwrite(STDERR, sprintf("Concurrency worker %d failed: %s: %s\n", $worker, $exception::class, $exception->getMessage()));
                    exit(3);
                }
            }

            $pids[] = $pid;
        }

        fclose($childSocket);
        fwrite($parentSocket, str_repeat('1', $workers));
        fclose($parentSocket);

        $statuses = [];
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
            $statuses[] = pcntl_wexitstatus($status);
        }

        DB::reconnect();

        return $statuses;
    }
}
