<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells staff (refund holders) that a customer cancelled an order. When money was
 * captured online, the refund is already RECORDED — this mail nudges an admin to
 * actually return the money via the PayOS dashboard.
 */
class OrderCancelledNotification extends Notification
{
    public function __construct(
        private readonly Order $order,
        private readonly bool $refundOwed,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("Khách đã huỷ đơn {$this->order->order_number}")
            ->line("Đơn hàng {$this->order->order_number} (tổng ".number_format((float) $this->order->total)."₫) vừa được khách tự huỷ. Tồn kho đã được hoàn lại.");

        if ($this->refundOwed) {
            $mail->line('⚠️ Đơn này đã thanh toán online — khoản hoàn tiền đã được GHI NHẬN. Vui lòng chuyển trả tiền cho khách qua PayOS dashboard.');
        }

        return $mail->line('Xem chi tiết trong trang quản trị đơn hàng.');
    }
}
