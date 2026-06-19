<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email verification link for SPA + API: the link points at the frontend verify
 * page (FRONTEND_URL/verify-email/{id}/{hash}), which then POSTs id+hash to
 * /api/auth/verify-email/{id}/{hash}. Queued so a slow/broken mail provider never
 * blocks registration.
 */
class VerifyEmailNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = $this->verificationUrl($notifiable);

        return (new MailMessage())
            ->subject('Xác thực địa chỉ email của bạn')
            ->greeting('Xin chào!')
            ->line('Nhấn nút bên dưới để xác thực địa chỉ email cho tài khoản Nestify của bạn.')
            ->action('Xác thực email', $url)
            ->line('Nếu bạn không tạo tài khoản, hãy bỏ qua email này.');
    }

    private function verificationUrl(object $notifiable): string
    {
        $base  = rtrim((string) config('app.frontend_url'), '/');
        $query = http_build_query([
            'id'   => $notifiable->getKey(),
            'hash' => sha1($notifiable->getEmailForVerification()),
        ]);

        return $base.'/verify-email?'.$query;
    }
}
