<?php

declare(strict_types=1);

namespace App\Providers;

use App\Events\ReviewSubmitted;
use App\Listeners\NotifyAdminNewReview;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Observers\OrderObserver;
use App\Observers\ProductObserver;
use App\Observers\ProductVariantObserver;
use App\Observers\ReviewObserver;
use App\Services\Payment\PaymentGatewayRegistry;
use App\Services\Payment\PayOsGateway;
use App\Services\Payment\StripeGateway;
use Cloudinary\Cloudinary;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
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
            $registry->register(new StripeGateway());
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
    }

    public function boot(): void
    {
        Event::listen(ReviewSubmitted::class, NotifyAdminNewReview::class);

        $this->configureRateLimiters();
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

        // AI chat: expensive downstream LLM calls — cap per user to bound cost.
        RateLimiter::for('ai', function (Request $request) {
            return Limit::perMinute(15)->by($request->user()?->id ?: $request->ip());
        });
    }
}
