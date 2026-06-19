<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to the customer when a payment attempt for their order fails
 * (PaymentFailed). Queued so the payment callback is never blocked.
 */
class PaymentFailedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Order $order) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = rtrim((string) config('app.frontend_url'), '/').'/orders/'.$this->order->id;

        return (new MailMessage())
            ->error()
            ->subject("Thanh toán đơn hàng #{$this->order->id} thất bại")
            ->greeting('Xin chào,')
            ->line("Rất tiếc, thanh toán cho đơn hàng #{$this->order->id} của bạn chưa thành công.")
            ->line('Đơn hàng vẫn được giữ chờ thanh toán. Bạn có thể thử thanh toán lại từ trang chi tiết đơn hàng.')
            ->action('Thử thanh toán lại', $url)
            ->line('Nếu bạn cần hỗ trợ, vui lòng liên hệ với chúng tôi.');
    }
}
