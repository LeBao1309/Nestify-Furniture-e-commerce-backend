<?php

declare(strict_types=1);

namespace Tests\Feature\Concurrency;

use App\Enums\OrderStatus;
use App\Exceptions\InsufficientStockException;
use App\Models\Cart;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\CartService;
use App\Services\OrderService;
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

        $statuses = $this->runInParallel(2, function () use ($user, $variant): int {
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

        $statuses = $this->runInParallel(2, function () use ($user, $order): int {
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

    /**
     * @param  callable(): int  $operation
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
                    exit($operation());
                } catch (Throwable) {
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
