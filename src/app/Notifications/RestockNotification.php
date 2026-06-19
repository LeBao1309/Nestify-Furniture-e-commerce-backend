<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\ProductVariant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Back-in-stock alert sent to wishlist subscribers (WishlistItem.notify_on_restock)
 * when a variant transitions from out-of-stock to available (VariantRestocked).
 */
class RestockNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly ProductVariant $variant) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $product = $this->variant->product;
        $name    = trim(($product?->name ?? 'Sản phẩm').' - '.$this->variant->name);
        $url     = $product
            ? rtrim((string) config('app.frontend_url'), '/').'/products/'.$product->slug
            : rtrim((string) config('app.frontend_url'), '/');

        return (new MailMessage())
            ->subject('Sản phẩm trong danh sách yêu thích đã có hàng trở lại')
            ->greeting('Tin vui!')
            ->line("\"{$name}\" trong danh sách yêu thích của bạn đã có hàng trở lại.")
            ->action('Mua ngay', $url)
            ->line('Hãy nhanh tay đặt hàng trước khi hết hàng lần nữa nhé!');
    }
}
