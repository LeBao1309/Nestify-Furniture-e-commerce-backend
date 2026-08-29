<?php

use App\Http\Controllers\AddressController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BulkSeoController;
use App\Http\Controllers\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Admin\CollectionController as AdminCollectionController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\HealthController;
use App\Http\Controllers\Admin\MediaLibraryController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\PaymentExceptionController as AdminPaymentExceptionController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\ProductAiController;
use App\Http\Controllers\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Admin\ProductMediaController;
use App\Http\Controllers\Admin\ProductVariantController as AdminProductVariantController;
use App\Http\Controllers\Admin\RefundPayoutDetailController as AdminRefundPayoutDetailController;
use App\Http\Controllers\Admin\ReturnRequestController as AdminReturnRequestController;
use App\Http\Controllers\Admin\ReviewModerationController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\UploadController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\VariantModelController;
use App\Http\Controllers\Admin\VoucherController as AdminVoucherController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\ProfileController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ChatbotController;
use App\Http\Controllers\CollectionController;
use App\Http\Controllers\JourneyContextController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PaymentSessionController;
use App\Http\Controllers\PaymentWebhookController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\RecentlyViewedController;
use App\Http\Controllers\RefundPayoutDetailController;
use App\Http\Controllers\ReturnRequestController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\RoomDraftController;
use App\Http\Controllers\RoomSceneController;
use App\Http\Controllers\VoucherWalletController;
use App\Http\Controllers\WishlistController;
use Illuminate\Support\Facades\Route;

// ─── Public ────────────────────────────────────────────────────────────────
// Credential endpoints are strictly throttled (brute-force / credential stuffing).
Route::middleware('throttle:auth')->group(function () {
    Route::post('auth/register', [RegisterController::class, 'store']);
    Route::post('auth/login', [LoginController::class, 'store']);
    Route::post('auth/admin/login', [LoginController::class, 'admin']);
    Route::post('auth/forgot-password', [PasswordResetController::class, 'sendLink']);
    Route::post('auth/reset-password', [PasswordResetController::class, 'reset']);
    Route::post('auth/verify-email', [EmailVerificationController::class, 'verify']);
});

// Resend verification email: authenticated but NOT behind `verified` (the whole
// point is to help users who haven't verified yet). Throttled to curb abuse.
Route::middleware('auth:sanctum')->group(function () {
    Route::get('auth/me', [LoginController::class, 'me']);
    Route::post('auth/logout', [LogoutController::class, 'destroy']);
    Route::post('auth/email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->middleware('throttle:6,1');
});

Route::get('categories', [CategoryController::class, 'index']);
Route::get('categories/{slug}', [CategoryController::class, 'show']);
Route::get('collections', [CollectionController::class, 'index']);
Route::get('collections/{slug}', [CollectionController::class, 'show']);
Route::get('voucher-campaigns', [VoucherWalletController::class, 'campaigns']);
Route::get('products', [ProductController::class, 'index']);
Route::get('products/best-sellers', [ProductController::class, 'bestSellers']);
Route::get('products/featured', [ProductController::class, 'featured']);
Route::get('products/{slug}', [ProductController::class, 'show']);
Route::get('products/{slug}/reviews', [ReviewController::class, 'index']);
// Public shopping guidance. Sanctum identity is optional: authenticated customers
// keep a per-user budget, while guests are bounded by IP at both limiter layers.
Route::post('ai/chat', [ChatbotController::class, 'chat'])->middleware('throttle:ai');

Route::get('room-scenes/share/{token}', [RoomSceneController::class, 'showByToken']);
Route::post('room-drafts', [RoomDraftController::class, 'store'])->middleware('throttle:30,1');
Route::get('room-drafts/current', [RoomDraftController::class, 'show'])->middleware('throttle:60,1');
Route::put('room-drafts/current', [RoomDraftController::class, 'update'])->middleware('throttle:30,1');

Route::post('webhooks/payment/payos', [PaymentWebhookController::class, 'payos']);

// ─── Authed Customer ───────────────────────────────────────────────────────
Route::middleware(['auth:sanctum', 'verified'])->group(function () {
    Route::get('me/vouchers', [VoucherWalletController::class, 'wallet']);
    Route::patch('auth/profile', [ProfileController::class, 'update']);

    Route::apiResource('addresses', AddressController::class)->except(['index', 'show']);
    Route::get('addresses', [AddressController::class, 'index']);
    Route::patch('addresses/{id}/default', [AddressController::class, 'setDefault']);

    Route::get('cart', [CartController::class, 'show']);
    Route::post('cart/items', [CartController::class, 'addItem']);
    Route::post('cart/items/{id}/removal', [CartController::class, 'removeItemWithRestore']);
    Route::post('cart/removals/{token}/restore', [CartController::class, 'restoreRemovedItem']);
    Route::patch('cart/items/{id}', [CartController::class, 'updateItem']);
    Route::delete('cart/items/{id}', [CartController::class, 'removeItem']);
    Route::get('cart/available-vouchers', [CartController::class, 'availableVouchers']);
    Route::post('cart/apply-voucher', [CartController::class, 'applyVoucher']);

    Route::get('orders', [OrderController::class, 'index']);
    Route::post('orders', [OrderController::class, 'store']);
    Route::get('orders/{id}', [OrderController::class, 'show']);
    Route::post('orders/{id}/payment-session', [PaymentSessionController::class, 'store'])->middleware('throttle:10,1');
    Route::post('orders/{id}/payment/reconcile', [PaymentSessionController::class, 'reconcile'])->middleware('throttle:20,1');
    Route::post('orders/{id}/cancel', [OrderController::class, 'cancel']);
    Route::post('orders/{id}/return-request', [ReturnRequestController::class, 'store']);
    Route::patch('return-requests/{id}/ship', [ReturnRequestController::class, 'ship']);
    Route::put('refunds/{refund}/payout-details', [RefundPayoutDetailController::class, 'store'])->middleware('throttle:10,1');

    Route::get('wishlist', [WishlistController::class, 'show']);
    Route::post('wishlist/items', [WishlistController::class, 'addItem']);
    Route::delete('wishlist/items/{id}', [WishlistController::class, 'removeItem']);
    Route::patch('wishlist/items/{id}', [WishlistController::class, 'updateItem']);
    Route::post('wishlist/items/{id}/move-to-cart', [WishlistController::class, 'moveToCart']);

    Route::post('products/{id}/reviews', [ReviewController::class, 'store']);
    Route::get('products/{id}/review-eligibility', [ReviewController::class, 'eligibility']);

    Route::apiResource('room-scenes', RoomSceneController::class)->except(['index', 'show']);
    Route::get('room-scenes', [RoomSceneController::class, 'index']);
    Route::get('room-scenes/{id}', [RoomSceneController::class, 'show']);
    Route::get('room-scenes/{id}/review', [RoomSceneController::class, 'review']);
    Route::post('room-scenes/{id}/share', [RoomSceneController::class, 'share']);
    Route::post('room-scenes/{id}/convert-to-order', [RoomSceneController::class, 'convertToOrder']);
    Route::post('room-scenes/{id}/add-to-cart', [RoomSceneController::class, 'addToCart']);
    Route::post('room-scenes/{id}/preview', [RoomSceneController::class, 'uploadPreview']);
    Route::post('room-drafts/claim', [RoomDraftController::class, 'claim'])->middleware('throttle:room-draft-claim');

    Route::post('media/sign', [PaymentWebhookController::class, 'signMedia']);

    Route::post('products/{slug}/view', [RecentlyViewedController::class, 'store']);
    Route::get('me/recently-viewed', [RecentlyViewedController::class, 'index']);
    Route::get('me/journey-context', [JourneyContextController::class, 'show']);
    Route::patch('me/personalization', [JourneyContextController::class, 'update']);
    Route::delete('me/personalization/history', [JourneyContextController::class, 'destroy']);
});

// ─── Admin ─────────────────────────────────────────────────────────────────
Route::prefix('admin')->middleware(['auth:sanctum'])->group(function () {
    // Shared kind-driven upload. UploadAssetRequest authorizes either content
    // permission; model files are stored on R2 by UploadController.
    Route::post('uploads', [UploadController::class, 'store']);

    Route::middleware('check.permission:manage_categories')->group(function () {
        // No `show`: AdminCategoryController doesn't implement it and the FE never
        // GETs a single admin category → don't register a route that would 500.
        Route::apiResource('categories', AdminCategoryController::class)->except(['show']);
    });
    Route::middleware('check.permission:manage_products')->group(function () {
        Route::get('collections/product-options', [AdminCollectionController::class, 'productOptions']);
        Route::apiResource('collections', AdminCollectionController::class);
        // AI draft generator — declared before the apiResource so the literal
        // "ai/description" segment is never mistaken for a {product} binding.
        Route::post('products/ai/description', [ProductAiController::class, 'generate'])->middleware('throttle:ai');

        // ── Bulk SEO generation + review ─────────────────────────────────────
        // Literal "seo/*" segments declared before the apiResource so they're
        // never mistaken for a {product} binding. The batch of AI calls is paced
        // by the queue (RateLimited 'ai-seo'), so no HTTP throttle here.
        Route::post('products/seo/bulk', [BulkSeoController::class, 'bulk']);
        Route::get('products/seo/drafts', [BulkSeoController::class, 'drafts']);
        Route::get('products/seo/bulk/{batchId}', [BulkSeoController::class, 'batch']);
        Route::patch('products/{product}/seo/draft', [BulkSeoController::class, 'updateDraft']);
        Route::post('products/{product}/seo/draft/apply', [BulkSeoController::class, 'apply']);
        Route::post('products/{product}/seo/draft/dismiss', [BulkSeoController::class, 'dismiss']);

        Route::apiResource('products', AdminProductController::class);
        Route::post('products/{id}/variants/bulk', [AdminProductVariantController::class, 'bulkStore']);
        Route::post('products/{id}/variants', [AdminProductVariantController::class, 'store']);
        Route::patch('variants/{id}', [AdminProductVariantController::class, 'update']);
        Route::get('inventory/low-stock', [AdminProductVariantController::class, 'lowStock']);
        Route::get('inventory/variants', [AdminProductVariantController::class, 'inventory']);
        Route::get('variants/{variant}/stock-movements', [AdminProductVariantController::class, 'movements']);
        Route::get('variants/{variant}/stock-movements/export', [AdminProductVariantController::class, 'exportMovements']);
        Route::post('variants/{variant}/stock-adjustments', [AdminProductVariantController::class, 'adjustStock']);
        Route::post('variants/{variant}/model/presign', [VariantModelController::class, 'presign']);
        Route::post('variants/{variant}/model/measure', [VariantModelController::class, 'measure']);
        Route::post('variants/{variant}/model/confirm', [VariantModelController::class, 'confirm']);

        // ── Product Media ────────────────────────────────────────────────────
        // Decision: reorder is declared BEFORE the {media} wildcard route so that
        // the literal segment "reorder" is matched first and not treated as a media ID.
        Route::post('products/{product}/media', [ProductMediaController::class, 'store']);
        Route::patch('products/{product}/media/reorder', [ProductMediaController::class, 'reorder']);
        Route::post('products/{product}/media/attach', [ProductMediaController::class, 'attach']);
        // {media} wildcard PATCH declared AFTER reorder so "reorder" isn't matched as an ID.
        Route::patch('products/{product}/media/{media}', [ProductMediaController::class, 'update']);
        Route::delete('products/{product}/media/{media}', [ProductMediaController::class, 'destroy']);

        // ── Media Library (reusable assets, standalone from product attachments) ──
        Route::get('media', [MediaLibraryController::class, 'index']);
        Route::post('media', [MediaLibraryController::class, 'store']);
        Route::patch('media/{asset}', [MediaLibraryController::class, 'update']);
        Route::delete('media/{asset}', [MediaLibraryController::class, 'destroy']);
    });
    Route::middleware('check.permission:manage_orders')->group(function () {
        Route::get('orders', [AdminOrderController::class, 'index']);
        Route::get('orders/{id}', [AdminOrderController::class, 'show']);
        Route::patch('orders/{id}/status', [AdminOrderController::class, 'updateStatus']);
        Route::patch('orders/{id}/shipment', [AdminOrderController::class, 'updateShipmentMetadata']);
        Route::post('orders/{id}/collect-cod', [AdminOrderController::class, 'collectCod']);
        Route::get('return-requests', [AdminReturnRequestController::class, 'index']);
        Route::patch('return-requests/{id}', [AdminReturnRequestController::class, 'review']);
        Route::patch('return-requests/{id}/receive', [AdminReturnRequestController::class, 'receive']);
    });
    Route::middleware('check.permission:refund')->group(function () {
        Route::post('orders/{id}/refund', [AdminOrderController::class, 'refund']);
        Route::post('orders/{id}/refund/complete', [AdminOrderController::class, 'completeManualRefund']);
        Route::post('refunds/{refund}/processing', [AdminOrderController::class, 'startRefund']);
        Route::post('refunds/{refund}/complete', [AdminOrderController::class, 'completeRefund']);
        Route::post('refunds/{refund}/failed', [AdminOrderController::class, 'failRefund']);
        Route::post('refunds/{refund}/needs-review', [AdminOrderController::class, 'reviewRefund']);
        Route::post('refunds/{refund}/cancel', [AdminOrderController::class, 'cancelRefund']);
        Route::post('refunds/{refund}/payout-details/verify', [AdminRefundPayoutDetailController::class, 'verify']);
        Route::post('refunds/{refund}/payout-details/request-correction', [AdminRefundPayoutDetailController::class, 'requestCorrection']);
        Route::post('return-requests/{id}/refund', [AdminReturnRequestController::class, 'recordRefund']);
        Route::post('return-requests/{id}/complete', [AdminReturnRequestController::class, 'complete']);
        Route::get('payment-exceptions', [AdminPaymentExceptionController::class, 'index']);
        Route::post('payment-exceptions/{id}/resolve-refund', [AdminPaymentExceptionController::class, 'resolveByRefund']);
    });
    Route::middleware('check.permission:moderate_reviews')->group(function () {
        Route::get('reviews', [ReviewModerationController::class, 'index']);
        Route::patch('reviews/{id}/approve', [ReviewModerationController::class, 'approve']);
        Route::patch('reviews/{id}/reject', [ReviewModerationController::class, 'reject']);
    });
    Route::middleware('check.permission:manage_vouchers')->group(function () {
        Route::get('vouchers/assignable', [AdminVoucherController::class, 'assignable']);
        Route::post('vouchers/{voucher}/grant', [AdminVoucherController::class, 'grant']);
        Route::apiResource('vouchers', AdminVoucherController::class);
    });
    Route::middleware('check.permission:manage_users')->group(function () {
        Route::get('users', [UserController::class, 'index']);
        Route::post('users', [UserController::class, 'store']);
        Route::get('roles', [RoleController::class, 'index']);
        Route::post('roles', [RoleController::class, 'store']);
        Route::patch('roles/{role}', [RoleController::class, 'update']);
        Route::delete('roles/{role}', [RoleController::class, 'destroy']);
        Route::get('permissions', [PermissionController::class, 'index']);
        Route::patch('users/{id}/roles', [UserController::class, 'assignRoles']);
        Route::patch('users/{id}/status', [UserController::class, 'setStatus']);
    });
    Route::middleware('check.permission:view_audit')->group(function () {
        Route::get('audit-logs', [AuditLogController::class, 'index']);
    });
    Route::middleware('check.permission:view_health')->group(function () {
        Route::get('health/deep', [HealthController::class, 'deep']);
    });
    Route::middleware('check.permission:view_dashboard')->group(function () {
        Route::get('dashboard', [DashboardController::class, 'index']);
    });
});
