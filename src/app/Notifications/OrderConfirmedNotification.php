<?php
namespace App\Notifications;
use App\Models\Order;
use Illuminate\Notifications\Notification;
use Illuminate\Notifications\Messages\MailMessage;

class OrderConfirmedNotification extends Notification
{
    public function __construct(public readonly Order $order) {}
    public function via(object $notifiable): array { return ['mail']; }
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Đơn hàng của bạn đã được xác nhận')->line('TODO: implement');
    }
}
