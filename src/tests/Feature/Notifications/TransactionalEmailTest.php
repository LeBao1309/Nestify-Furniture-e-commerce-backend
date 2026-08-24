<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\Wishlist;
use App\Models\WishlistItem;
use App\Notifications\OrderConfirmedNotification;
use App\Notifications\PaymentFailedNotification;
use App\Notifications\RestockNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Ground-truth tests for the transactional-email layer. These exercise the FULL
 * wiring (event dispatch → registered listener → notification) and additionally
 * render each MailMessage to prove the body is real content, not a 'TODO' stub.
 */
class TransactionalEmailTest extends TestCase
{
    use RefreshDatabase;

    private const CHECKSUM_KEY = 'test_checksum_key';

    protected function setUp(): void
    {
        parent::setUp();
        config(['payment.payos.checksum_key' => self::CHECKSUM_KEY]);
    }

    private function payosPayload(int $orderId, string $code): array
    {
        // PayOS posts a nested envelope; the signature is over the inner `data` object.
        $data = [
            'amount' => 500000,
            'code' => $code,
            'orderCode' => $orderId,
            'paymentLinkId' => 'plink-email-'.$orderId,
            'reference' => 'FT-EMAIL-'.$orderId.'-'.$code,
        ];
        ksort($data);
        $signed = collect($data)->map(fn ($v, $k) => "{$k}={$v}")->implode('&');

        return [
            'code' => $code,
            'desc' => $code === '00' ? 'success' : 'failed',
            'success' => $code === '00',
            'data' => $data,
            'signature' => hash_hmac('sha256', $signed, self::CHECKSUM_KEY),
        ];
    }

    public function test_successful_payment_emails_order_confirmation_to_customer(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $order = Order::factory()->create([
            'user_id' => $user->id,
            'status' => OrderStatus::PendingPayment,
            'total' => '500000.00',
        ]);
        $item = OrderItem::factory()->create(['order_id' => $order->id, 'quantity' => 2]);
        $item->variant()->update(['reserved_quantity' => 2]);

        $this->postJson('/api/webhooks/payment/payos', $this->payosPayload($order->id, '00'))->assertOk();

        Notification::assertSentTo($user, OrderConfirmedNotification::class);
    }

    public function test_failed_payment_emails_failure_notice_to_customer(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $order = Order::factory()->create([
            'user_id' => $user->id,
            'status' => OrderStatus::PendingPayment,
            'total' => '500000.00',
        ]);

        $this->postJson('/api/webhooks/payment/payos', $this->payosPayload($order->id, '01'))->assertOk();

        Notification::assertSentTo($user, PaymentFailedNotification::class);
    }

    public function test_restock_emails_wishlist_subscribers_only(): void
    {
        Notification::fake();

        $variant = ProductVariant::factory()->create(['stock_quantity' => 0, 'reserved_quantity' => 0]);

        $subscriber = User::factory()->create();
        $wishlist = Wishlist::create(['user_id' => $subscriber->id]);
        WishlistItem::create([
            'wishlist_id' => $wishlist->id,
            'product_id' => $variant->product_id,
            'variant_id' => $variant->id,
            'notify_on_restock' => true,
            'added_at' => now(),
        ]);

        $optedOut = User::factory()->create();
        $wishlist2 = Wishlist::create(['user_id' => $optedOut->id]);
        WishlistItem::create([
            'wishlist_id' => $wishlist2->id,
            'product_id' => $variant->product_id,
            'variant_id' => $variant->id,
            'notify_on_restock' => false,
            'added_at' => now(),
        ]);

        // Restock via Eloquent so the ProductVariantObserver fires VariantRestocked.
        $variant->update(['stock_quantity' => 5]);

        Notification::assertSentTo($subscriber, RestockNotification::class);
        Notification::assertNotSentTo($optedOut, RestockNotification::class);
    }

    public function test_notification_bodies_are_real_not_stub(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create(['name' => 'Ghế Sofa']);
        $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'name' => 'Xám']);
        $order = Order::factory()->create(['user_id' => $user->id, 'total' => '500000.00']);
        OrderItem::factory()->create(['order_id' => $order->id, 'quantity' => 2]);
        $order->load('items');

        $confirmed = (string) (new OrderConfirmedNotification($order))->toMail($user)->render();
        $failed = (string) (new PaymentFailedNotification($order))->toMail($user)->render();
        $restock = (string) (new RestockNotification($variant))->toMail($user)->render();

        foreach (['confirmed' => $confirmed, 'failed' => $failed, 'restock' => $restock] as $label => $html) {
            $this->assertStringNotContainsStringIgnoringCase('TODO', $html, "{$label} mail still contains a TODO stub");
        }

        $this->assertStringContainsString("#{$order->id}", $confirmed);
        $this->assertStringContainsString('Thấy rõ trước khi chọn.', $confirmed);
        $this->assertStringContainsString("#{$order->id}", $failed);
        $this->assertStringContainsString('Ghế Sofa', $restock);
    }
}
