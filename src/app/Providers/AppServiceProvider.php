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
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Event;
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
    }
}
