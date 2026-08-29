<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Voucher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class VoucherGrantedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Voucher $voucher) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = rtrim((string) config('app.frontend_url'), '/').'/account/vouchers';

        return (new MailMessage)
            ->subject('Nestify gửi tặng bạn một voucher')
            ->greeting("Xin chào {$notifiable->name},")
            ->line("Nestify đã gửi voucher {$this->voucher->code} vào tài khoản của bạn.")
            ->line('Voucher sẽ xuất hiện trong giỏ hàng khi đơn đáp ứng đủ điều kiện.')
            ->action('Xem ví voucher', $url)
            ->line('Mã chỉ sử dụng được bằng tài khoản đã được tặng.');
    }
}
