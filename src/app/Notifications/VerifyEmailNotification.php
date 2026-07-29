<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email verification link for SPA + API. The link points at the frontend verify
 * page (FRONTEND_URL/verify-email?id=&expires=&signature=), which then POSTs those
 * params to /api/auth/verify-email. Queued so a slow/broken mail provider never
 * blocks registration.
 *
 * The token is an HMAC over id|email|expires keyed by APP_KEY plus an expiry
 * timestamp — so a link cannot be forged without the app key and stops working
 * after {@see self::EXPIRY_MINUTES}. (Replaces the earlier bare sha1(email), which
 * was guessable from a known email and never expired.)
 */
class VerifyEmailNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** How long a verification link stays valid. */
    public const EXPIRY_MINUTES = 60;

    /**
     * The signed token binding the user id + email + expiry. Both the mail (sign)
     * and the controller (verify) call this so the formula lives in one place.
     */
    public static function signature(int|string $id, string $email, int $expires): string
    {
        return hash_hmac('sha256', $id.'|'.$email.'|'.$expires, (string) config('app.key'));
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = $this->verificationUrl($notifiable);
        $name = trim((string) ($notifiable->name ?? ''));

        return (new MailMessage)
            ->subject('Hoàn tất tài khoản Nestify của bạn')
            ->greeting($name !== '' ? "Chào {$name}," : 'Chào bạn,')
            ->line('Chỉ còn một bước để hoàn tất tài khoản và giữ các lựa chọn của bạn an toàn.')
            ->action('Xác thực email', $url)
            ->line('Liên kết có hiệu lực trong 60 phút.')
            ->line('Nếu bạn không tạo tài khoản Nestify, bạn có thể bỏ qua email này.');
    }

    private function verificationUrl(object $notifiable): string
    {
        $base = rtrim((string) config('app.frontend_url'), '/');
        $id = $notifiable->getKey();
        $expires = now()->addMinutes(self::EXPIRY_MINUTES)->timestamp;

        $query = http_build_query([
            'id' => $id,
            'expires' => $expires,
            'signature' => self::signature($id, $notifiable->getEmailForVerification(), $expires),
        ]);

        return $base.'/verify-email?'.$query;
    }
}
