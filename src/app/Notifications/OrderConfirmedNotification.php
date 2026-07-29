<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to the customer when their order's payment is confirmed (OrderPaid).
 * Queued so a slow/broken SMTP provider never blocks the payment callback.
 */
class OrderConfirmedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Order $order) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $itemCount = (int) $this->order->items->sum('quantity');
        $total = number_format((float) $this->order->total, 0, ',', '.');
        $url = rtrim((string) config('app.frontend_url'), '/').'/orders/'.$this->order->id;
        $name = trim((string) ($notifiable->name ?? ''));

        return (new MailMessage)
            ->subject("Đơn hàng #{$this->order->id} đã được xác nhận")
            ->greeting($name !== '' ? "Cảm ơn {$name}," : 'Cảm ơn bạn,')
            ->line("Thanh toán cho đơn hàng #{$this->order->id} đã được xác nhận. Nestify đang chuẩn bị bước tiếp theo.")
            ->line("Số lượng sản phẩm: {$itemCount}")
            ->line("Tổng thanh toán: {$total}đ")
            ->action('Xem chi tiết đơn hàng', $url)
            ->line('Bạn có thể mở chi tiết đơn hàng bất cứ lúc nào để kiểm tra trạng thái và thông tin giao nhận.');
    }
}
