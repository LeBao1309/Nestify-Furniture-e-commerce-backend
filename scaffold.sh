#!/bin/bash
# =============================================================
# Nestify — Laravel 11 Backend Directory Scaffold
# =============================================================

set -e
ROOT="$1"

if [ -z "$ROOT" ]; then
    echo "Usage: ./scaffold.sh <project-root>"
    exit 1
fi

# =============================================================
# Docker
# =============================================================
mkdir -p "$ROOT/docker/php"
mkdir -p "$ROOT/docker/nginx"

# =============================================================
# App — Controllers
# =============================================================

# [Decision Log] Auth tách riêng — không thuộc domain nào cụ thể.
mkdir -p "$ROOT/app/Http/Controllers/Auth"

# [Decision Log] Admin controllers tách folder riêng — cùng layer structure
# nhưng route group riêng (/api/admin/...) với middleware authorize.
mkdir -p "$ROOT/app/Http/Controllers/Admin"

# Customer-facing controllers ở root Controllers/
# Không tạo subfolder per-domain — Laravel convention giữ flat.

# =============================================================
# App — Middleware
# =============================================================
mkdir -p "$ROOT/app/Http/Middleware"

# =============================================================
# App — Form Requests (Validation)
# =============================================================

# [Decision Log] Tách subfolder per-domain cho Requests vì số lượng lớn.
# Mỗi domain có 3-5 request classes → flat sẽ thành 30+ files khó scan.
mkdir -p "$ROOT/app/Http/Requests/Auth"
mkdir -p "$ROOT/app/Http/Requests/Address"
mkdir -p "$ROOT/app/Http/Requests/Product"
mkdir -p "$ROOT/app/Http/Requests/Cart"
mkdir -p "$ROOT/app/Http/Requests/Order"
mkdir -p "$ROOT/app/Http/Requests/Voucher"
mkdir -p "$ROOT/app/Http/Requests/Review"
mkdir -p "$ROOT/app/Http/Requests/RoomScene"
mkdir -p "$ROOT/app/Http/Requests/Chatbot"
mkdir -p "$ROOT/app/Http/Requests/Admin"

# =============================================================
# App — Resources (API Response Transformation)
# =============================================================
mkdir -p "$ROOT/app/Http/Resources"

# =============================================================
# App — Models
# =============================================================
mkdir -p "$ROOT/app/Models"

# =============================================================
# App — Services (Business Logic)
# =============================================================

# [Decision Log] Service layer tách khỏi Controller — Controller chỉ
# validate + delegate + return response. Không có business logic trong Controller.
mkdir -p "$ROOT/app/Services"

# =============================================================
# App — Repositories (Chỉ khi cần complex queries)
# =============================================================

# [Decision Log] Không tạo repository cho mọi model — over-engineering.
# Chỉ tạo cho domain cần complex queries: Product (full-text + JSONB filter),
# Embedding (vector similarity search), AuditLog (complex filtering).
# Các domain đơn giản dùng Eloquent trực tiếp trong Service.

# =============================================================
# App — Enums
# =============================================================

# [Decision Log] PHP 8.3 native enums thay vì string constants.
# Type-safe, IDE-friendly, không cần validation thủ công.
mkdir -p "$ROOT/app/Enums"

# =============================================================
# App — Events & Listeners
# =============================================================
mkdir -p "$ROOT/app/Events"
mkdir -p "$ROOT/app/Listeners"

# =============================================================
# App — Observers
# =============================================================

# [Decision Log] Observer ghi outbox events khi Product/Review thay đổi.
# Tách khỏi Service — SRP: Service xử lý business logic, Observer xử lý side effects.
mkdir -p "$ROOT/app/Observers"

# =============================================================
# App — Jobs (Queue)
# =============================================================
mkdir -p "$ROOT/app/Jobs"

# =============================================================
# App — Actions (Single-purpose operations)
# =============================================================

# [Decision Log] Action pattern cho operations phức tạp mà không thuộc
# 1 service cụ thể, hoặc cần reuse across multiple services.
# Ví dụ: ApplyVoucher, CreateOrderFromScene, ProcessEmbedding.
mkdir -p "$ROOT/app/Actions"

# =============================================================
# App — DTOs (Data Transfer Objects)
# =============================================================

# [Decision Log] DTO thay vì truyền array giữa layers.
# Type-safe, IDE autocomplete, không bị typo key name.
mkdir -p "$ROOT/app/DTOs"

# =============================================================
# App — Exceptions
# =============================================================
mkdir -p "$ROOT/app/Exceptions"

# =============================================================
# App — Notifications
# =============================================================
mkdir -p "$ROOT/app/Notifications"

# =============================================================
# App — Policies (Authorization)
# =============================================================
mkdir -p "$ROOT/app/Policies"

# =============================================================
# App — Providers
# =============================================================
mkdir -p "$ROOT/app/Providers"

# =============================================================
# App — Console (Artisan Commands)
# =============================================================
mkdir -p "$ROOT/app/Console/Commands"

# =============================================================
# App — Support / Helpers
# =============================================================
mkdir -p "$ROOT/app/Support"

# =============================================================
# Config
# =============================================================
mkdir -p "$ROOT/config"

# =============================================================
# Database
# =============================================================
mkdir -p "$ROOT/database/migrations"
mkdir -p "$ROOT/database/seeders"
mkdir -p "$ROOT/database/factories"

# =============================================================
# Routes
# =============================================================
mkdir -p "$ROOT/routes"

# =============================================================
# Tests
# =============================================================
mkdir -p "$ROOT/tests/Feature/Auth"
mkdir -p "$ROOT/tests/Feature/Product"
mkdir -p "$ROOT/tests/Feature/Cart"
mkdir -p "$ROOT/tests/Feature/Order"
mkdir -p "$ROOT/tests/Feature/Voucher"
mkdir -p "$ROOT/tests/Feature/Review"
mkdir -p "$ROOT/tests/Feature/RoomScene"
mkdir -p "$ROOT/tests/Feature/Chatbot"
mkdir -p "$ROOT/tests/Feature/Admin"
mkdir -p "$ROOT/tests/Unit/Services"
mkdir -p "$ROOT/tests/Unit/Actions"

# =============================================================
# Storage
# =============================================================
mkdir -p "$ROOT/storage/app/public"
mkdir -p "$ROOT/storage/framework/cache"
mkdir -p "$ROOT/storage/framework/sessions"
mkdir -p "$ROOT/storage/framework/views"
mkdir -p "$ROOT/storage/logs"

# =============================================================
# Create placeholder files
# =============================================================

# ----- Models -----
for model in User Role Permission Address \
    Category Product ProductVariant ProductMedia \
    Cart CartItem \
    Order OrderItem OrderShippingAddress \
    Payment Voucher VoucherUsage \
    Review ReviewComment \
    RoomScene RoomSceneItem \
    OutboxEvent Embedding AuditLog; do
    touch "$ROOT/app/Models/${model}.php"
done

# ----- Enums -----
for enum in UserStatus ProductStatus OrderStatus PaymentStatus \
    ReviewStatus VoucherType MediaType OutboxEventStatus EventType; do
    touch "$ROOT/app/Enums/${enum}.php"
done

# ----- Controllers (Customer) -----
for ctrl in AuthController ProductController CategoryController \
    CartController OrderController VoucherController \
    ReviewController ReviewCommentController \
    RoomSceneController ChatbotController \
    AddressController PaymentWebhookController; do
    touch "$ROOT/app/Http/Controllers/${ctrl}.php"
done

# ----- Controllers (Auth) -----
for ctrl in RegisterController LoginController LogoutController \
    PasswordResetController EmailVerificationController; do
    touch "$ROOT/app/Http/Controllers/Auth/${ctrl}.php"
done

# ----- Controllers (Admin) -----
for ctrl in CategoryController ProductController ProductVariantController \
    OrderController VoucherController ReviewModerationController \
    AuditLogController RoleController UserController; do
    touch "$ROOT/app/Http/Controllers/Admin/${ctrl}.php"
done

# ----- Middleware -----
for mw in EnsureEmailVerified ForceJsonResponse \
    CheckPermission CheckRole; do
    touch "$ROOT/app/Http/Middleware/${mw}.php"
done

# ----- Services -----
for svc in AuthService ProductService CategoryService \
    CartService OrderService PaymentService \
    VoucherService ReviewService \
    RoomSceneService ChatbotService \
    EmbeddingService CloudinaryService \
    AddressService AuditLogService; do
    touch "$ROOT/app/Services/${svc}.php"
done

# ----- Actions -----
for act in ApplyVoucher ReserveInventory ReleaseInventory \
    CreateOrderFromScene ProcessOutboxEvents \
    GenerateEmbedding SnapshotOrderData; do
    touch "$ROOT/app/Actions/${act}.php"
done

# ----- DTOs -----
for dto in ProductFilterDTO CartItemDTO \
    OrderCreateDTO VoucherApplyDTO \
    EmbeddingChunkDTO ChatbotQueryDTO; do
    touch "$ROOT/app/DTOs/${dto}.php"
done

# ----- Observers -----
for obs in ProductObserver ReviewObserver \
    OrderObserver; do
    touch "$ROOT/app/Observers/${obs}.php"
done

# ----- Jobs -----
for job in ProcessEmbeddingJob SendOrderConfirmationJob \
    ReleaseExpiredReservationsJob; do
    touch "$ROOT/app/Jobs/${job}.php"
done

# ----- Events & Listeners -----
touch "$ROOT/app/Events/OrderPlaced.php"
touch "$ROOT/app/Events/OrderPaid.php"
touch "$ROOT/app/Events/PaymentFailed.php"
touch "$ROOT/app/Events/ReviewSubmitted.php"
touch "$ROOT/app/Listeners/SendOrderConfirmation.php"
touch "$ROOT/app/Listeners/NotifyAdminNewReview.php"

# ----- Notifications -----
for notif in OrderConfirmedNotification PaymentFailedNotification \
    ReviewApprovedNotification; do
    touch "$ROOT/app/Notifications/${notif}.php"
done

# ----- Policies -----
for pol in AddressPolicy OrderPolicy ReviewPolicy \
    ReviewCommentPolicy RoomScenePolicy; do
    touch "$ROOT/app/Policies/${pol}.php"
done

# ----- Exceptions -----
for exc in InsufficientStockException VoucherExhaustedException \
    PaymentFailedException DuplicateReviewException; do
    touch "$ROOT/app/Exceptions/${exc}.php"
done

# ----- Resources -----
for res in UserResource ProductResource ProductVariantResource \
    CategoryResource CartResource OrderResource \
    PaymentResource VoucherResource ReviewResource \
    ReviewCommentResource RoomSceneResource \
    AddressResource AuditLogResource \
    ProductCollection OrderCollection ReviewCollection; do
    touch "$ROOT/app/Http/Resources/${res}.php"
done

# ----- Console Commands -----
touch "$ROOT/app/Console/Commands/ProcessOutboxCommand.php"
touch "$ROOT/app/Console/Commands/ReleaseExpiredReservationsCommand.php"

# ----- Support -----
touch "$ROOT/app/Support/helpers.php"

# ----- Routes -----
touch "$ROOT/routes/api.php"
touch "$ROOT/routes/console.php"

# ----- Config (custom) -----
touch "$ROOT/config/cloudinary.php"
touch "$ROOT/config/openai.php"
touch "$ROOT/config/payment.php"

# ----- Database -----
touch "$ROOT/database/seeders/DatabaseSeeder.php"
touch "$ROOT/database/seeders/RolePermissionSeeder.php"
touch "$ROOT/database/seeders/CategorySeeder.php"

echo ""
echo "✓ Scaffold complete: $(find "$ROOT" -type f | wc -l) files, $(find "$ROOT" -type d | wc -l) directories"
echo ""
