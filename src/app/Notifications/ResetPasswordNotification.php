<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Password-reset link for SPA + API: points at the frontend reset page
 * (FRONTEND_URL/reset-password?token=...&email=...), which then POSTs to
 * /api/auth/reset-password. Queued so a slow/broken mail provider never blocks
 * the forgot-password request.
 */
class ResetPasswordNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $base = rtrim((string) config('app.frontend_url'), '/');
        $query = http_build_query([
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);
        $url = $base.'/reset-password?'.$query;

        $expire = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);
        $name = trim((string) ($notifiable->name ?? ''));

        return (new MailMessage)
            ->subject('Đặt lại mật khẩu Nestify')
            ->greeting($name !== '' ? "Chào {$name}," : 'Chào bạn,')
            ->line('Nestify nhận được yêu cầu tạo mật khẩu mới cho tài khoản của bạn.')
            ->action('Đặt lại mật khẩu', $url)
            ->line("Liên kết này có hiệu lực trong {$expire} phút và chỉ nên được mở bởi bạn.")
            ->line('Nếu bạn không gửi yêu cầu, không cần làm gì thêm; mật khẩu hiện tại vẫn được giữ nguyên.');
    }
}
