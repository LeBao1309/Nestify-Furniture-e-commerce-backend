<?php

declare(strict_types=1);

namespace App\Providers;

use App\Events\OrderCancelledByCustomer;
use App\Events\OrderPaid;
use App\Events\PaymentFailed;
use App\Events\ReviewSubmitted;
use App\Events\VariantRestocked;
use App\Listeners\NotifyAdminNewReview;
use App\Listeners\NotifyAdminOrderCancelled;
use App\Listeners\SendOrderPaidNotification;
use App\Listeners\SendPaymentFailedNotification;
use App\Listeners\SendRestockNotifications;
use App\Models\User;
use App\Services\Ai\AdcVertexTokenProvider;
use App\Services\Ai\VertexTokenProvider;
use App\Services\Payment\PaymentGatewayRegistry;
use App\Services\Payment\PayOsGateway;
use Cloudinary\Cloudinary;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        /*
         * Decision: Bind the Cloudinary client as a singleton so we pay the
         * config-reading and object-construction cost only once per request.
         * Credentials come from config/cloudinary.php (env-driven) — not hardcoded.
         */
        $this->app->singleton(PaymentGatewayRegistry::class, function () {
            $registry = new PaymentGatewayRegistry();
            $registry->register(new PayOsGateway());
            return $registry;
        });

        $this->app->singleton(Cloudinary::class, function () {
            return new Cloudinary([
                'cloud' => [
                    'cloud_name' => config('cloudinary.cloud_name'),
                    'api_key'    => config('cloudinary.api_key'),
                    'api_secret' => config('cloudinary.api_secret'),
                ],
            ]);
        });

        $this->app->singleton(
            VertexTokenProvider::class,
            AdcVertexTokenProvider::class,
        );
    }

    public function boot(): void
    {
        Event::listen(ReviewSubmitted::class, NotifyAdminNewReview::class);
        Event::listen(OrderPaid::class, SendOrderPaidNotification::class);
        Event::listen(PaymentFailed::class, SendPaymentFailedNotification::class);
        Event::listen(VariantRestocked::class, SendRestockNotifications::class);
        Event::listen(OrderCancelledByCustomer::class, NotifyAdminOrderCancelled::class);

        $this->configureAuthorization();
        $this->configureRateLimiters();
    }

    /**
     * Wire the permission system into Laravel's Gate so `$user->can('manage_x')`
     * (used by CheckPermission middleware and FormRequest::authorize) resolves
     * against the user's roles → permissions in the database.
     *
     * Without this, no ability is ever defined and `can()` returns false for
     * everyone — including super_admin — making the whole admin area 403.
     */
    private function configureAuthorization(): void
    {
        Gate::before(function (User $user, string $ability) {
            // super_admin bypasses every permission check.
            if ($user->hasRole('super_admin')) {
                return true;
            }

            // Grant if any of the user's roles carries this permission slug;
            // otherwise return null to fall through (→ denied, as no ability is defined).
            return $user->hasPermission($ability) ? true : null;
        });
    }

    /**
     * Named rate limiters (anti-DDoS / brute-force).
     *
     * Keyed by authenticated user id when available, otherwise client IP, so a
     * single abusive client cannot exhaust the budget for everyone.
     */
    private function configureRateLimiters(): void
    {
        // Global default applied to the whole API group (see bootstrap/app.php).
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });

        // Credential endpoints (login/register/forgot/reset/verify): strict, to
        // throttle brute-force and credential stuffing. Keyed by email+IP so one
        // attacker hammering many accounts from one IP is still capped by the IP rule.
        RateLimiter::for('auth', function (Request $request) {
            $email = (string) $request->input('email');

            return [
                Limit::perMinute(5)->by(mb_strtolower($email) . '|' . $request->ip()),
                Limit::perMinute(20)->by($request->ip()),
            ];
        });

        RateLimiter::for('room-draft-claim', function (Request $request) {
            $token = (string) $request->header('X-Room-Draft-Token');

            return [
                // A bearer draft secret gets its own budget even when an attacker rotates accounts or IPs.
                Limit::perMinute(5)->by('draft-token|'.hash('sha256', $token)),
                Limit::perMinute(20)->by('draft-ip|'.$request->ip()),
            ];
        });

        // AI chat: expensive downstream LLM calls — authenticated users are keyed
        // by account; public guests fall back to IP so anonymous access stays bounded.
        RateLimiter::for('ai', function (Request $request) {
            return Limit::perMinute(15)->by($request->user()?->id ?: $request->ip());
        });

        // Bulk SEO generation jobs: a single global limiter (not per-user) that
        // throttles queued GenerateSeoDraftJob AI calls under the LLM rate quota,
        // so a large batch drains at a sustainable pace instead of hitting 429s.
        RateLimiter::for('ai-seo', fn () => Limit::perMinute(10));
    }
}
