<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Review;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewReviewSubmittedNotification extends Notification
{
    public function __construct(private readonly Review $review) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Có đánh giá mới cần duyệt')
            ->line("Sản phẩm \"{$this->review->product->name}\" vừa nhận được một đánh giá mới (ID #{$this->review->id}, {$this->review->rating} sao) đang chờ duyệt.")
            ->line('Vui lòng vào trang quản trị để duyệt hoặc từ chối đánh giá này.');
    }
}
