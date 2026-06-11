<?php
namespace App\Notifications;

use App\Models\Review;
use Illuminate\Notifications\Notification;
use Illuminate\Notifications\Messages\MailMessage;

class ReviewApprovedNotification extends Notification
{
    public function __construct(private readonly Review $review) {}

    public function via(object $notifiable): array { return ['mail']; }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Đánh giá của bạn đã được duyệt')
            ->line("Đánh giá của bạn cho sản phẩm \"{$this->review->product->name}\" đã được duyệt và hiển thị công khai.")
            ->line('Cảm ơn bạn đã chia sẻ trải nghiệm với chúng tôi.');
    }
}
