# Dev Environment Full Bootstrap — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Bootstrap the complete Nestify dev environment — Docker infra + Laravel 13 in `src/` + 28 migrations + 27 models + ~210 skeleton files covering all layers.

**Architecture:** Infrastructure files created first (Tasks 1-3). User runs `composer create-project` + `make build` + `make up`. Tasks 4+ overlay domain-specific code onto the clean Laravel install. `src/` is bind-mounted into PHP-FPM at `/var/www`.

**Tech Stack:** Laravel 13 (PHP 8.4), PostgreSQL 16 + pgvector, Redis 7, Mailpit, Docker Compose, Pest 4

---

## IMPORTANT: Bootstrap Gate

After Task 3, stop and run these commands before continuing:

```powershell
# PowerShell
docker run --rm -v "${PWD}:/app" -w /app composer:2 create-project laravel/laravel:^13.0 src --prefer-dist
make build
make up
docker compose exec app php artisan --version
# Expected: Laravel Framework 13.x.x
```

Tasks 4+ require Laravel to exist in `src/`.

---

## Task 1: docker-compose.yml

**Files:**
- Create: `docker-compose.yml`

- [ ] **Create docker-compose.yml**

```yaml
services:
  app:
    build:
      context: .
      dockerfile: docker/php/Dockerfile
    container_name: nestify_app
    working_dir: /var/www
    volumes:
      - ./src:/var/www
    environment:
      - APP_ENV=${APP_ENV:-local}
    networks:
      - nestify
    depends_on:
      db:
        condition: service_healthy
      redis:
        condition: service_healthy

  nginx:
    image: nginx:1.27-alpine
    container_name: nestify_nginx
    ports:
      - "${APP_PORT:-8080}:80"
    volumes:
      - ./src:/var/www
      - ./docker/nginx/default.conf:/etc/nginx/conf.d/default.conf:ro
    networks:
      - nestify
    depends_on:
      - app

  db:
    image: pgvector/pgvector:pg16
    container_name: nestify_db
    environment:
      POSTGRES_DB: ${DB_DATABASE:-furniture}
      POSTGRES_USER: ${DB_USERNAME:-furniture}
      POSTGRES_PASSWORD: ${DB_PASSWORD:-secret}
    volumes:
      - pgdata:/var/lib/postgresql/data
    ports:
      - "${DB_PORT:-5432}:5432"
    networks:
      - nestify
    healthcheck:
      test: ["CMD-SHELL", "pg_isready -U ${DB_USERNAME:-furniture}"]
      interval: 5s
      timeout: 5s
      retries: 5

  redis:
    image: redis:7-alpine
    container_name: nestify_redis
    ports:
      - "${REDIS_PORT:-6379}:6379"
    networks:
      - nestify
    healthcheck:
      test: ["CMD", "redis-cli", "ping"]
      interval: 5s
      timeout: 3s
      retries: 5

  mailpit:
    image: axllent/mailpit:latest
    container_name: nestify_mailpit
    ports:
      - "${MAILPIT_UI_PORT:-8025}:8025"
      - "${MAILPIT_SMTP_PORT:-1025}:1025"
    networks:
      - nestify

networks:
  nestify:
    driver: bridge

volumes:
  pgdata:
```

- [ ] **Commit**

```bash
git add docker-compose.yml
git commit -m "feat: add docker-compose.yml with src/ bind mount"
```

---

## Task 2: nginx config

**Files:**
- Modify: `docker/nginx/default.conf`

- [ ] **Replace docker/nginx/default.conf**

```nginx
server {
    listen 80;
    server_name _;
    root /var/www/public;
    index index.php;

    charset utf-8;
    client_max_body_size 50M;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    error_page 404 /index.php;

    location ~ \.php$ {
        fastcgi_pass app:9000;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }

    gzip on;
    gzip_types text/plain application/json application/javascript text/css;
    gzip_min_length 1024;
}
```

- [ ] **Commit**

```bash
git add docker/nginx/default.conf
git commit -m "feat: update nginx config for src/ layout"
```

---

## Task 3: Makefile update

**Files:**
- Modify: `Makefile`

- [ ] **Replace Makefile**

```makefile
.PHONY: help build up down restart logs shell db-shell redis-shell \
        install migrate seed fresh queue schedule test lint bootstrap

help:
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | \
		awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-15s\033[0m %s\n", $$1, $$2}'

build: ## Build Docker images
	docker compose build --no-cache

up: ## Start all containers
	docker compose up -d

down: ## Stop containers
	docker compose down

restart: ## Restart containers
	docker compose restart

logs: ## Tail logs
	docker compose logs -f

shell: ## Bash in app container
	docker compose exec app sh

db-shell: ## psql shell
	docker compose exec db psql -U furniture -d furniture

redis-shell: ## redis-cli
	docker compose exec redis redis-cli

install: ## composer install + key:generate + migrate
	docker compose exec app composer install --no-interaction
	docker compose exec app php artisan key:generate
	docker compose exec app php artisan migrate

migrate: ## Run new migrations
	docker compose exec app php artisan migrate

seed: ## Run seeders
	docker compose exec app php artisan db:seed

fresh: ## Drop + migrate + seed
	docker compose exec app php artisan migrate:fresh --seed

queue: ## Start queue worker
	docker compose exec app php artisan queue:work --tries=3 --backoff=5

schedule: ## Run scheduler once
	docker compose exec app php artisan schedule:run

test: ## Run test suite
	docker compose exec app php artisan test

lint: ## Laravel Pint check
	docker compose exec app ./vendor/bin/pint --test

lint-fix: ## Laravel Pint fix
	docker compose exec app ./vendor/bin/pint
```

- [ ] **Commit**

```bash
git add Makefile
git commit -m "feat: update Makefile for src/ layout"
```

---

## ⚠ BOOTSTRAP GATE — Run before continuing

```powershell
docker run --rm -v "${PWD}:/app" -w /app composer:2 `
    create-project laravel/laravel:^13.0 src --prefer-dist
make build
make up
docker compose exec app php artisan --version
```

Expected output: `Laravel Framework 13.x.x`

---

## Task 4: bootstrap/app.php

**Files:**
- Modify: `src/bootstrap/app.php`

- [ ] **Replace src/bootstrap/app.php**

```php
<?php

use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\EnsureEmailVerified;
use App\Http\Middleware\ForceJsonResponse;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\VoucherExhaustedException;
use App\Exceptions\VoucherNotApplicableException;
use App\Exceptions\OrderAlreadyPaidException;
use App\Exceptions\PaymentSignatureInvalidException;
use App\Exceptions\DuplicateReviewException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\Auth\AuthenticationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/api/health',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->append(ForceJsonResponse::class);
        $middleware->alias([
            'check.permission' => CheckPermission::class,
            'verified'         => EnsureEmailVerified::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (InsufficientStockException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'INSUFFICIENT_STOCK', 'message' => $e->getMessage(), 'details' => $e->details()]], 409);
        });
        $exceptions->render(function (VoucherExhaustedException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'VOUCHER_EXHAUSTED', 'message' => $e->getMessage()]], 409);
        });
        $exceptions->render(function (VoucherNotApplicableException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'VOUCHER_NOT_APPLICABLE', 'message' => $e->getMessage()]], 400);
        });
        $exceptions->render(function (OrderAlreadyPaidException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'ORDER_ALREADY_PAID', 'message' => $e->getMessage()]], 409);
        });
        $exceptions->render(function (PaymentSignatureInvalidException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'PAYMENT_SIGNATURE_INVALID', 'message' => $e->getMessage()]], 400);
        });
        $exceptions->render(function (DuplicateReviewException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'DUPLICATE_REVIEW', 'message' => $e->getMessage()]], 409);
        });
        $exceptions->render(function (AuthenticationException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'UNAUTHENTICATED', 'message' => 'Vui lòng đăng nhập.']], 401);
        });
        $exceptions->render(function (ValidationException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'VALIDATION_FAILED', 'message' => 'Dữ liệu không hợp lệ.', 'details' => ['fields' => $e->errors()]]], 422);
        });
    })
    ->create();
```

- [ ] **Verify**

```bash
docker compose exec app php artisan route:list --path=api/health
# Expected: shows GET api/health route
```

- [ ] **Commit**

```bash
git add src/bootstrap/app.php
git commit -m "feat: configure Laravel 13 bootstrap — middleware, exception handler"
```

---

## Task 5: Custom configs

**Files:**
- Create: `src/config/payment.php`
- Create: `src/config/openai.php`
- Create: `src/config/cloudinary.php`

- [ ] **Create src/config/payment.php**

```php
<?php

return [
    'drivers' => explode(',', env('PAYMENT_GATEWAYS', 'payos')),

    'payos' => [
        'client_id'    => env('PAYOS_CLIENT_ID'),
        'api_key'      => env('PAYOS_API_KEY'),
        'checksum_key' => env('PAYOS_CHECKSUM_KEY'),
        'return_url'   => env('PAYOS_RETURN_URL', env('FRONTEND_URL').'/checkout/return'),
        'cancel_url'   => env('PAYOS_CANCEL_URL', env('FRONTEND_URL').'/checkout/cancel'),
    ],

    'stripe' => [
        'public_key'     => env('STRIPE_PUBLIC_KEY'),
        'secret_key'     => env('STRIPE_SECRET_KEY'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'currency'       => env('STRIPE_CURRENCY', 'vnd'),
    ],
];
```

- [ ] **Create src/config/openai.php**

```php
<?php

return [
    'api_key'          => env('OPENAI_API_KEY'),
    'embedding_model'  => env('OPENAI_EMBEDDING_MODEL', 'text-embedding-3-small'),
    'chat_model'       => env('OPENAI_CHAT_MODEL', 'gpt-4o-mini'),
    'daily_token_budget' => (int) env('OPENAI_DAILY_TOKEN_BUDGET', 200000),
];
```

- [ ] **Create src/config/cloudinary.php**

```php
<?php

return [
    'cloud_name' => env('CLOUDINARY_CLOUD_NAME'),
    'api_key'    => env('CLOUDINARY_API_KEY'),
    'api_secret' => env('CLOUDINARY_API_SECRET'),
    'signed_url_ttl' => 300, // 5 minutes
];
```

- [ ] **Commit**

```bash
git add src/config/payment.php src/config/openai.php src/config/cloudinary.php
git commit -m "feat: add payment, openai, cloudinary config files"
```

---

## Task 6: Enums

**Files:** Create `src/app/Enums/` — 9 files

- [ ] **Create all enum files**

`src/app/Enums/UserStatus.php`:
```php
<?php
namespace App\Enums;
enum UserStatus: string {
    case Active   = 'active';
    case Archived = 'archived';
}
```

`src/app/Enums/ProductStatus.php`:
```php
<?php
namespace App\Enums;
enum ProductStatus: string {
    case Active   = 'active';
    case Archived = 'archived';
}
```

`src/app/Enums/OrderStatus.php`:
```php
<?php
namespace App\Enums;
enum OrderStatus: string {
    case PendingPayment = 'pending_payment';
    case Paid           = 'paid';
    case Processing     = 'processing';
    case Shipped        = 'shipped';
    case Delivered      = 'delivered';
    case Cancelled      = 'cancelled';
}
```

`src/app/Enums/PaymentStatus.php`:
```php
<?php
namespace App\Enums;
enum PaymentStatus: string {
    case Pending            = 'pending';
    case Success            = 'success';
    case Failed             = 'failed';
    case Refunded           = 'refunded';
    case PartiallyRefunded  = 'partially_refunded';
}
```

`src/app/Enums/ReviewStatus.php`:
```php
<?php
namespace App\Enums;
enum ReviewStatus: string {
    case Pending  = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
```

`src/app/Enums/VoucherType.php`:
```php
<?php
namespace App\Enums;
enum VoucherType: string {
    case Percentage = 'percentage';
    case Fixed      = 'fixed';
}
```

`src/app/Enums/MediaType.php`:
```php
<?php
namespace App\Enums;
enum MediaType: string {
    case Image = 'image';
    case Video = 'video';
}
```

`src/app/Enums/OutboxEventStatus.php`:
```php
<?php
namespace App\Enums;
enum OutboxEventStatus: string {
    case Pending    = 'pending';
    case Processing = 'processing';
    case Processed  = 'processed';
    case Failed     = 'failed';
}
```

`src/app/Enums/EventType.php`:
```php
<?php
namespace App\Enums;
enum EventType: string {
    case Created = 'created';
    case Updated = 'updated';
    case Deleted = 'deleted';
}
```

- [ ] **Commit**

```bash
git add src/app/Enums/
git commit -m "feat: add all 9 PHP 8.3 backed enums"
```

---

## Task 7: Exceptions

**Files:** Create `src/app/Exceptions/` — 6 files

- [ ] **Create exception files**

`src/app/Exceptions/InsufficientStockException.php`:
```php
<?php
namespace App\Exceptions;
use RuntimeException;
class InsufficientStockException extends RuntimeException
{
    public function __construct(
        private readonly int $variantId,
        private readonly int $requested,
        private readonly int $available,
    ) {
        parent::__construct('Sản phẩm không đủ số lượng trong kho.');
    }

    public function details(): array
    {
        return ['variant_id' => $this->variantId, 'requested' => $this->requested, 'available' => $this->available];
    }
}
```

`src/app/Exceptions/VoucherExhaustedException.php`:
```php
<?php
namespace App\Exceptions;
use RuntimeException;
class VoucherExhaustedException extends RuntimeException
{
    public function __construct() { parent::__construct('Mã giảm giá đã hết lượt sử dụng.'); }
}
```

`src/app/Exceptions/VoucherNotApplicableException.php`:
```php
<?php
namespace App\Exceptions;
use RuntimeException;
class VoucherNotApplicableException extends RuntimeException
{
    public function __construct(string $reason = 'Mã giảm giá không áp dụng được.')
    { parent::__construct($reason); }
}
```

`src/app/Exceptions/OrderAlreadyPaidException.php`:
```php
<?php
namespace App\Exceptions;
use RuntimeException;
class OrderAlreadyPaidException extends RuntimeException
{
    public function __construct() { parent::__construct('Đơn hàng đã được thanh toán.'); }
}
```

`src/app/Exceptions/PaymentSignatureInvalidException.php`:
```php
<?php
namespace App\Exceptions;
use RuntimeException;
class PaymentSignatureInvalidException extends RuntimeException
{
    public function __construct() { parent::__construct('Chữ ký webhook không hợp lệ.'); }
}
```

`src/app/Exceptions/DuplicateReviewException.php`:
```php
<?php
namespace App\Exceptions;
use RuntimeException;
class DuplicateReviewException extends RuntimeException
{
    public function __construct() { parent::__construct('Bạn đã đánh giá sản phẩm này rồi.'); }
}
```

- [ ] **Commit**

```bash
git add src/app/Exceptions/
git commit -m "feat: add 6 domain exceptions"
```

---

## Task 8: Middleware

**Files:** Create `src/app/Http/Middleware/` — 3 files

- [ ] **Create ForceJsonResponse.php**

`src/app/Http/Middleware/ForceJsonResponse.php`:
```php
<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ForceJsonResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');
        return $next($request);
    }
}
```

- [ ] **Create CheckPermission.php**

`src/app/Http/Middleware/CheckPermission.php`:
```php
<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['error' => ['code' => 'UNAUTHENTICATED', 'message' => 'Vui lòng đăng nhập.']], 401);
        }

        $hasPermission = $user->roles()
            ->whereHas('permissions', fn ($q) => $q->where('slug', $permission))
            ->exists();

        if (! $hasPermission) {
            return response()->json(['error' => ['code' => 'FORBIDDEN', 'message' => 'Bạn không có quyền thực hiện thao tác này.']], 403);
        }

        return $next($request);
    }
}
```

- [ ] **Create EnsureEmailVerified.php**

`src/app/Http/Middleware/EnsureEmailVerified.php`:
```php
<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureEmailVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user() || ! $request->user()->email_verified_at) {
            return response()->json(['error' => ['code' => 'FORBIDDEN', 'message' => 'Vui lòng xác thực email trước.']], 403);
        }
        return $next($request);
    }
}
```

- [ ] **Verify middleware registered**

```bash
docker compose exec app php artisan route:list 2>&1 | head -5
# Should not error — bootstrap/app.php registered the aliases
```

- [ ] **Commit**

```bash
git add src/app/Http/Middleware/
git commit -m "feat: add ForceJsonResponse, CheckPermission, EnsureEmailVerified middleware"
```

---

## Task 9: Migrations — Group 1 & 2 (Foundation)

**Files:** Create 8 migration files in `src/database/migrations/`

> Run `docker compose exec app php artisan make:migration <name>` to get the timestamp prefix, then replace the content. Or create files manually with prefix `2026_05_01_000NNN_`.

- [ ] **Migration 0001: enable vector extension**

`2026_05_01_000001_enable_vector_extension.php`:
```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS vector');
    }
    public function down(): void {} // never drop in production
};
```

- [ ] **Migration 0002: users**

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('status')->default('active'); // UserStatus enum
            $table->timestamp('email_verified_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('users'); }
};
```

- [ ] **Migration 0003: roles**

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('display_name');
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('roles'); }
};
```

- [ ] **Migration 0004: permissions**

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('display_name');
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('permissions'); }
};
```

- [ ] **Migration 0005: categories**

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('image_url')->nullable();
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('categories'); }
};
```

- [ ] **Migration 0006: vouchers**

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('type');                              // VoucherType enum
            $table->decimal('value', 8, 2);
            $table->decimal('max_discount', 8, 2)->nullable();  // cap for percentage
            $table->decimal('min_order_value', 12, 2)->default(0);
            $table->unsignedInteger('max_usage_total');
            $table->unsignedInteger('current_usage')->default(0);
            $table->unsignedInteger('max_usage_per_user')->default(1);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('vouchers'); }
};
```

- [ ] **Migration 0007: role_permission**

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('role_permission', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->primary(['role_id', 'permission_id']);
        });
    }
    public function down(): void { Schema::dropIfExists('role_permission'); }
};
```

- [ ] **Migration 0008: user_role**

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('user_role', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->primary(['user_id', 'role_id']);
        });
    }
    public function down(): void { Schema::dropIfExists('user_role'); }
};
```

- [ ] **Migration 0009: addresses**

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('recipient_name');
            $table->string('phone', 20);
            $table->string('address_line1');
            $table->string('address_line2')->nullable();
            $table->string('city');
            $table->string('province');
            $table->string('postal_code')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });
        // Partial unique index: max 1 default per user
        DB::statement('CREATE UNIQUE INDEX addresses_user_default ON addresses (user_id) WHERE is_default = TRUE');
    }
    public function down(): void { Schema::dropIfExists('addresses'); }
};
```

- [ ] **Verify Group 1-2 runs**

```bash
docker compose exec app php artisan migrate --pretend 2>&1 | grep -E "Running|Error"
```

- [ ] **Commit**

```bash
git add src/database/migrations/
git commit -m "feat: add migrations group 1-2 — foundation tables"
```

---

## Task 10: Migrations — Group 3 (Catalog)

- [ ] **Migration 0010: products**

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->jsonb('attributes')->default('{}');
            $table->string('status')->default('active'); // ProductStatus
            $table->timestamps();
        });
        DB::statement('CREATE INDEX products_attributes_gin ON products USING GIN (attributes)');
        // Generated tsvector for full-text search
        DB::statement("ALTER TABLE products ADD COLUMN search_vector tsvector GENERATED ALWAYS AS (to_tsvector('simple', coalesce(name,'') || ' ' || coalesce(description,''))) STORED");
        DB::statement('CREATE INDEX products_search_vector_gin ON products USING GIN (search_vector)');
    }
    public function down(): void { Schema::dropIfExists('products'); }
};
```

- [ ] **Migration 0011: product_variants**

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('sku')->unique();
            $table->string('name');
            $table->jsonb('attributes')->default('{}');
            $table->decimal('price', 12, 2);
            $table->unsignedInteger('stock_quantity')->default(0);
            $table->unsignedInteger('reserved_quantity')->default(0);
            $table->string('model_3d_url')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        DB::statement('ALTER TABLE product_variants ADD CONSTRAINT reserved_lte_stock CHECK (reserved_quantity <= stock_quantity)');
        DB::statement('CREATE INDEX product_variants_attributes_gin ON product_variants USING GIN (attributes)');
    }
    public function down(): void { Schema::dropIfExists('product_variants'); }
};
```

- [ ] **Migration 0012: product_media**

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('product_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('url');
            $table->string('type')->default('image'); // MediaType enum
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('alt_text')->nullable();
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('product_media'); }
};
```

- [ ] **Commit**

```bash
git add src/database/migrations/
git commit -m "feat: add migrations group 3 — catalog tables"
```

---

## Task 11: Migrations — Group 4 (Cart + Wishlist)

- [ ] **Migration 0013: carts**

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('carts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('carts'); }
};
```

- [ ] **Migration 0014: cart_items**

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('cart_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cart_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price_snapshot', 12, 2); // price when added to cart
            $table->timestamps();
            $table->unique(['cart_id', 'variant_id']);
        });
    }
    public function down(): void { Schema::dropIfExists('cart_items'); }
};
```

- [ ] **Migration 0015: wishlists**

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('wishlists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('wishlists'); }
};
```

- [ ] **Migration 0016: wishlist_items**

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('wishlist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wishlist_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->boolean('notify_on_restock')->default(true);
            $table->timestamp('added_at')->useCurrent();
            $table->timestamps();
            $table->unique(['wishlist_id', 'variant_id']);
        });
    }
    public function down(): void { Schema::dropIfExists('wishlist_items'); }
};
```

- [ ] **Commit**

```bash
git add src/database/migrations/
git commit -m "feat: add migrations group 4 — cart and wishlist tables"
```

---

## Task 12: Migrations — Group 5 & 6 (Order + Payment + Review)

- [ ] **Migration 0017: orders**

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('voucher_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status')->default('pending_payment'); // OrderStatus
            $table->decimal('subtotal', 12, 2);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index('status');
        });
    }
    public function down(): void { Schema::dropIfExists('orders'); }
};
```

- [ ] **Migration 0018: order_items**

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->decimal('unit_price', 12, 2);
            $table->unsignedInteger('quantity');
            $table->jsonb('variant_snapshot'); // full snapshot — immutable
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('order_items'); }
};
```

- [ ] **Migration 0019: order_shipping_addresses**

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('order_shipping_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('recipient_name');
            $table->string('phone', 20);
            $table->string('address_line1');
            $table->string('address_line2')->nullable();
            $table->string('city');
            $table->string('province');
            $table->string('postal_code')->nullable();
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('order_shipping_addresses'); }
};
```

- [ ] **Migration 0020: payments**

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('gateway'); // payos | stripe
            $table->string('gateway_transaction_id')->unique();
            $table->string('status')->default('pending'); // PaymentStatus
            $table->decimal('amount', 12, 2);
            $table->jsonb('raw_response')->nullable();
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('payments'); }
};
```

- [ ] **Migration 0021: voucher_usages**

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('voucher_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('voucher_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['voucher_id', 'order_id']);
        });
    }
    public function down(): void { Schema::dropIfExists('voucher_usages'); }
};
```

- [ ] **Migration 0022: reviews**

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('rating'); // 1-5
            $table->string('title')->nullable();
            $table->text('body');
            $table->string('status')->default('pending'); // ReviewStatus
            $table->timestamps();
            $table->unique(['product_id', 'user_id']);
        });
    }
    public function down(): void { Schema::dropIfExists('reviews'); }
};
```

- [ ] **Migration 0023: review_comments**

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('review_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('review_comments'); }
};
```

- [ ] **Commit**

```bash
git add src/database/migrations/
git commit -m "feat: add migrations group 5-6 — order, payment, review tables"
```

---

## Task 13: Migrations — Group 7 & 8 (3D + AI + Audit)

- [ ] **Migration 0024: room_scenes**

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('room_scenes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('width', 8, 2);
            $table->decimal('depth', 8, 2);
            $table->decimal('height', 8, 2);
            $table->string('share_token')->unique()->nullable();
            $table->boolean('is_public')->default(false);
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('room_scenes'); }
};
```

- [ ] **Migration 0025: room_scene_items**

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('room_scene_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_scene_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            // Transform: position, rotation, scale
            $table->decimal('pos_x', 10, 4)->default(0);
            $table->decimal('pos_y', 10, 4)->default(0);
            $table->decimal('pos_z', 10, 4)->default(0);
            $table->decimal('rot_x', 10, 4)->default(0);
            $table->decimal('rot_y', 10, 4)->default(0);
            $table->decimal('rot_z', 10, 4)->default(0);
            $table->decimal('scale_x', 10, 4)->default(1);
            $table->decimal('scale_y', 10, 4)->default(1);
            $table->decimal('scale_z', 10, 4)->default(1);
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('room_scene_items'); }
};
```

- [ ] **Migration 0026: outbox_events**

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('outbox_events', function (Blueprint $table) {
            $table->id();
            $table->string('entity_type');
            $table->unsignedBigInteger('entity_id');
            $table->string('event_type');                          // EventType enum
            $table->string('status')->default('pending');          // OutboxEventStatus
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('processed_at')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();
        });
        // Partial index — only pending/failed rows (processed rows excluded)
        DB::statement("CREATE INDEX outbox_events_worker ON outbox_events (status, created_at) WHERE status IN ('pending', 'failed')");
    }
    public function down(): void { Schema::dropIfExists('outbox_events'); }
};
```

- [ ] **Migration 0027: embeddings**

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('embeddings', function (Blueprint $table) {
            $table->id();
            $table->string('entity_type');
            $table->unsignedBigInteger('entity_id');
            $table->unsignedSmallInteger('chunk_index')->default(0);
            $table->text('content');
            $table->string('model_version');
            $table->timestamps();
            $table->unique(['entity_type', 'entity_id', 'chunk_index']);
        });
        DB::statement('ALTER TABLE embeddings ADD COLUMN embedding vector(1536)');
        DB::statement('CREATE INDEX embeddings_hnsw ON embeddings USING hnsw (embedding vector_cosine_ops)');
    }
    public function down(): void { Schema::dropIfExists('embeddings'); }
};
```

- [ ] **Migration 0028: audit_logs**

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action');
            $table->string('entity_type')->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->jsonb('old_values')->nullable();
            $table->jsonb('new_values')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
        });
        DB::statement('ALTER TABLE audit_logs ADD COLUMN ip_address inet');
        DB::statement('CREATE INDEX audit_logs_entity ON audit_logs (entity_type, entity_id)');
    }
    public function down(): void { Schema::dropIfExists('audit_logs'); }
};
```

- [ ] **Run all migrations and verify**

```bash
docker compose exec app php artisan migrate:fresh
docker compose exec app php artisan tinker --execute="echo DB::select(\"SELECT count(*) as c FROM information_schema.tables WHERE table_schema='public'\")[0]->c;"
# Expected: 28 (or 29 with Laravel's jobs table for queue)
```

- [ ] **Commit**

```bash
git add src/database/migrations/
git commit -m "feat: add migrations group 7-8 — room_scenes, embeddings, audit_logs"
```

---

## Task 14: Models

**Files:** Create 27 model files in `src/app/Models/`

- [ ] **Create User.php**

```php
<?php
namespace App\Models;
use App\Enums\UserStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'status', 'email_verified_at'];
    protected $hidden   = ['password', 'remember_token'];
    protected $casts    = ['status' => UserStatus::class, 'email_verified_at' => 'datetime', 'password' => 'hashed'];

    public function roles()        { return $this->belongsToMany(Role::class, 'user_role'); }
    public function addresses()    { return $this->hasMany(Address::class); }
    public function cart()         { return $this->hasOne(Cart::class); }
    public function wishlist()     { return $this->hasOne(Wishlist::class); }
    public function orders()       { return $this->hasMany(Order::class); }
    public function reviews()      { return $this->hasMany(Review::class); }
    public function roomScenes()   { return $this->hasMany(RoomScene::class); }
    public function auditLogs()    { return $this->hasMany(AuditLog::class); }

    public function scopeActive($query) { return $query->where('status', UserStatus::Active); }
}
```

- [ ] **Create Role.php**

```php
<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Role extends Model
{
    use HasFactory;
    protected $fillable = ['name', 'display_name'];

    public function users()       { return $this->belongsToMany(User::class, 'user_role'); }
    public function permissions() { return $this->belongsToMany(Permission::class, 'role_permission'); }
}
```

- [ ] **Create Permission.php**

```php
<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class Permission extends Model
{
    protected $fillable = ['slug', 'display_name'];
    public function roles() { return $this->belongsToMany(Role::class, 'role_permission'); }
}
```

- [ ] **Create Address.php**

```php
<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Address extends Model
{
    use HasFactory;
    protected $fillable = ['user_id','recipient_name','phone','address_line1','address_line2','city','province','postal_code','is_default'];
    protected $casts    = ['is_default' => 'boolean'];

    public function user() { return $this->belongsTo(User::class); }
}
```

- [ ] **Create Category.php**

```php
<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Category extends Model
{
    use HasFactory;
    protected $fillable = ['parent_id','name','slug','description','image_url'];

    public function parent()   { return $this->belongsTo(Category::class, 'parent_id'); }
    public function children() { return $this->hasMany(Category::class, 'parent_id'); }
    public function products() { return $this->hasMany(Product::class); }
    public function scopeRoot($query) { return $query->whereNull('parent_id'); }
}
```

- [ ] **Create Product.php**

```php
<?php
namespace App\Models;
use App\Enums\ProductStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Product extends Model
{
    use HasFactory;
    protected $fillable = ['category_id','name','slug','description','attributes','status'];
    protected $casts    = ['attributes' => 'array', 'status' => ProductStatus::class];

    public function category()      { return $this->belongsTo(Category::class); }
    public function variants()      { return $this->hasMany(ProductVariant::class); }
    public function media()         { return $this->hasMany(ProductMedia::class)->orderBy('position'); }
    public function reviews()       { return $this->hasMany(Review::class); }
    public function outboxEvents()  { return $this->morphMany(OutboxEvent::class, 'entity'); }

    public function scopeActive($query)    { return $query->where('status', ProductStatus::Active); }
    public function scopeSearch($query, string $term) {
        return $query->whereRaw("search_vector @@ to_tsquery('simple', ?)", [$term]);
    }
}
```

- [ ] **Create ProductVariant.php**

```php
<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ProductVariant extends Model
{
    use HasFactory;
    protected $fillable = ['product_id','sku','name','attributes','price','stock_quantity','reserved_quantity','model_3d_url','is_active'];
    protected $casts    = ['attributes' => 'array', 'price' => 'decimal:2', 'is_active' => 'boolean'];

    public function product()        { return $this->belongsTo(Product::class); }
    public function cartItems()      { return $this->hasMany(CartItem::class, 'variant_id'); }
    public function wishlistItems()  { return $this->hasMany(WishlistItem::class, 'variant_id'); }
    public function orderItems()     { return $this->hasMany(OrderItem::class, 'variant_id'); }
    public function roomSceneItems() { return $this->hasMany(RoomSceneItem::class, 'variant_id'); }

    public function getAvailableStockAttribute(): int
    {
        return $this->stock_quantity - $this->reserved_quantity;
    }
    public function scopeActive($query) { return $query->where('is_active', true); }
    public function scopeInStock($query) { return $query->whereRaw('stock_quantity - reserved_quantity > 0'); }
}
```

- [ ] **Create ProductMedia.php**

```php
<?php
namespace App\Models;
use App\Enums\MediaType;
use Illuminate\Database\Eloquent\Model;

class ProductMedia extends Model
{
    protected $fillable = ['product_id','url','type','position','alt_text'];
    protected $casts    = ['type' => MediaType::class];
    public function product() { return $this->belongsTo(Product::class); }
}
```

- [ ] **Create Cart.php**

```php
<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class Cart extends Model
{
    protected $fillable = ['user_id'];
    public function user()  { return $this->belongsTo(User::class); }
    public function items() { return $this->hasMany(CartItem::class); }
}
```

- [ ] **Create CartItem.php**

```php
<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class CartItem extends Model
{
    protected $fillable = ['cart_id','variant_id','quantity','unit_price_snapshot'];
    protected $casts    = ['unit_price_snapshot' => 'decimal:2'];

    public function cart()    { return $this->belongsTo(Cart::class); }
    public function variant() { return $this->belongsTo(ProductVariant::class, 'variant_id'); }
}
```

- [ ] **Create Wishlist.php**

```php
<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class Wishlist extends Model
{
    protected $fillable = ['user_id'];
    public function user()  { return $this->belongsTo(User::class); }
    public function items() { return $this->hasMany(WishlistItem::class); }
}
```

- [ ] **Create WishlistItem.php**

```php
<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class WishlistItem extends Model
{
    protected $fillable = ['wishlist_id','variant_id','notify_on_restock','added_at'];
    protected $casts    = ['notify_on_restock' => 'boolean', 'added_at' => 'datetime'];

    public function wishlist() { return $this->belongsTo(Wishlist::class); }
    public function variant()  { return $this->belongsTo(ProductVariant::class, 'variant_id'); }
}
```

- [ ] **Create Order.php**

```php
<?php
namespace App\Models;
use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Order extends Model
{
    use HasFactory;
    protected $fillable = ['user_id','voucher_id','status','subtotal','discount_amount','total','notes'];
    protected $casts    = ['status' => OrderStatus::class, 'subtotal' => 'decimal:2', 'discount_amount' => 'decimal:2', 'total' => 'decimal:2'];

    public function user()            { return $this->belongsTo(User::class); }
    public function voucher()         { return $this->belongsTo(Voucher::class); }
    public function items()           { return $this->hasMany(OrderItem::class); }
    public function shippingAddress() { return $this->hasOne(OrderShippingAddress::class); }
    public function payments()        { return $this->hasMany(Payment::class); }
    public function reviews()         { return $this->hasMany(Review::class); }

    public function scopePendingPayment($query) { return $query->where('status', OrderStatus::PendingPayment); }
    public function scopeExpired($query) {
        return $query->pendingPayment()->where('created_at', '<', now()->subMinutes(30));
    }
}
```

- [ ] **Create OrderItem.php**

```php
<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
    protected $fillable = ['order_id','variant_id','unit_price','quantity','variant_snapshot'];
    protected $casts    = ['unit_price' => 'decimal:2', 'variant_snapshot' => 'array'];

    public function order()   { return $this->belongsTo(Order::class); }
    public function variant() { return $this->belongsTo(ProductVariant::class, 'variant_id'); }
}
```

- [ ] **Create OrderShippingAddress.php**

```php
<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class OrderShippingAddress extends Model
{
    protected $fillable = ['order_id','recipient_name','phone','address_line1','address_line2','city','province','postal_code'];
    public function order() { return $this->belongsTo(Order::class); }
}
```

- [ ] **Create Payment.php**

```php
<?php
namespace App\Models;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $fillable = ['order_id','gateway','gateway_transaction_id','status','amount','raw_response'];
    protected $casts    = ['status' => PaymentStatus::class, 'amount' => 'decimal:2', 'raw_response' => 'array'];

    public function order() { return $this->belongsTo(Order::class); }
}
```

- [ ] **Create Voucher.php**

```php
<?php
namespace App\Models;
use App\Enums\VoucherType;
use Illuminate\Database\Eloquent\Model;

class Voucher extends Model
{
    protected $fillable = ['code','type','value','max_discount','min_order_value','max_usage_total','current_usage','max_usage_per_user','starts_at','expires_at','status'];
    protected $casts    = ['type' => VoucherType::class, 'value' => 'decimal:2', 'max_discount' => 'decimal:2', 'starts_at' => 'datetime', 'expires_at' => 'datetime'];

    public function usages() { return $this->hasMany(VoucherUsage::class); }
    public function orders() { return $this->hasMany(Order::class); }
    public function scopeActive($query) { return $query->where('status', 'active'); }
}
```

- [ ] **Create VoucherUsage.php**

```php
<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class VoucherUsage extends Model
{
    protected $fillable = ['voucher_id','user_id','order_id'];
    public function voucher() { return $this->belongsTo(Voucher::class); }
    public function user()    { return $this->belongsTo(User::class); }
    public function order()   { return $this->belongsTo(Order::class); }
}
```

- [ ] **Create Review.php**

```php
<?php
namespace App\Models;
use App\Enums\ReviewStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Review extends Model
{
    use HasFactory;
    protected $fillable = ['product_id','user_id','order_id','rating','title','body','status'];
    protected $casts    = ['status' => ReviewStatus::class, 'rating' => 'integer'];

    public function product()  { return $this->belongsTo(Product::class); }
    public function user()     { return $this->belongsTo(User::class); }
    public function order()    { return $this->belongsTo(Order::class); }
    public function comments() { return $this->hasMany(ReviewComment::class); }

    public function scopeApproved($query) { return $query->where('status', ReviewStatus::Approved); }
}
```

- [ ] **Create ReviewComment.php**

```php
<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class ReviewComment extends Model
{
    protected $fillable = ['review_id','user_id','body'];
    public function review() { return $this->belongsTo(Review::class); }
    public function user()   { return $this->belongsTo(User::class); }
}
```

- [ ] **Create RoomScene.php**

```php
<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class RoomScene extends Model
{
    use HasFactory;
    protected $fillable = ['user_id','name','description','width','depth','height','share_token','is_public'];
    protected $casts    = ['is_public' => 'boolean', 'width' => 'decimal:2', 'depth' => 'decimal:2', 'height' => 'decimal:2'];

    public function user()  { return $this->belongsTo(User::class); }
    public function items() { return $this->hasMany(RoomSceneItem::class); }
    public function scopePublic($query) { return $query->where('is_public', true)->whereNotNull('share_token'); }
}
```

- [ ] **Create RoomSceneItem.php**

```php
<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class RoomSceneItem extends Model
{
    protected $fillable = ['room_scene_id','variant_id','pos_x','pos_y','pos_z','rot_x','rot_y','rot_z','scale_x','scale_y','scale_z'];
    protected $casts    = ['pos_x'=>'decimal:4','pos_y'=>'decimal:4','pos_z'=>'decimal:4','rot_x'=>'decimal:4','rot_y'=>'decimal:4','rot_z'=>'decimal:4','scale_x'=>'decimal:4','scale_y'=>'decimal:4','scale_z'=>'decimal:4'];

    public function scene()   { return $this->belongsTo(RoomScene::class, 'room_scene_id'); }
    public function variant() { return $this->belongsTo(ProductVariant::class, 'variant_id'); }
}
```

- [ ] **Create OutboxEvent.php**

```php
<?php
namespace App\Models;
use App\Enums\OutboxEventStatus;
use App\Enums\EventType;
use Illuminate\Database\Eloquent\Model;

class OutboxEvent extends Model
{
    protected $fillable = ['entity_type','entity_id','event_type','status','attempts','processed_at','error_message'];
    protected $casts    = ['status' => OutboxEventStatus::class, 'event_type' => EventType::class, 'processed_at' => 'datetime'];

    public function scopePending($query)    { return $query->whereIn('status', [OutboxEventStatus::Pending, OutboxEventStatus::Failed]); }
}
```

- [ ] **Create Embedding.php**

```php
<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class Embedding extends Model
{
    protected $fillable = ['entity_type','entity_id','chunk_index','content','model_version'];
    // embedding vector column is handled via raw DB queries (pgvector)
}
```

- [ ] **Create AuditLog.php**

```php
<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    protected $fillable = ['user_id','action','entity_type','entity_id','old_values','new_values','ip_address','user_agent'];
    protected $casts    = ['old_values' => 'array', 'new_values' => 'array'];
    public $timestamps  = true;
    // Append-only — no update/delete in application code

    public function user() { return $this->belongsTo(User::class); }
}
```

- [ ] **Install Sanctum and run fresh**

```bash
docker compose exec app composer require laravel/sanctum
docker compose exec app php artisan vendor:publish --provider="Laravel\Sanctum\SanctumServiceProvider"
docker compose exec app php artisan migrate:fresh
```

- [ ] **Verify models load**

```bash
docker compose exec app php artisan tinker --execute="echo App\Models\User::count();"
# Expected: 0 (no error)
```

- [ ] **Commit**

```bash
git add src/app/Models/ src/database/migrations/
git commit -m "feat: add 27 Eloquent models with relationships and casts"
```

---

## Task 15: Seeders

**Files:**
- Modify: `src/database/seeders/DatabaseSeeder.php`
- Create: `src/database/seeders/RolePermissionSeeder.php`
- Create: `src/database/seeders/CategorySeeder.php`

- [ ] **Create RolePermissionSeeder.php**

```php
<?php
namespace Database\Seeders;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            ['slug' => 'manage_categories',  'display_name' => 'Manage Categories'],
            ['slug' => 'manage_products',    'display_name' => 'Manage Products'],
            ['slug' => 'manage_orders',      'display_name' => 'Manage Orders'],
            ['slug' => 'manage_vouchers',    'display_name' => 'Manage Vouchers'],
            ['slug' => 'manage_users',       'display_name' => 'Manage Users'],
            ['slug' => 'moderate_reviews',   'display_name' => 'Moderate Reviews'],
            ['slug' => 'view_audit',         'display_name' => 'View Audit Logs'],
            ['slug' => 'view_health',        'display_name' => 'View Health Check'],
            ['slug' => 'refund',             'display_name' => 'Process Refunds'],
        ];

        foreach ($permissions as $p) {
            Permission::firstOrCreate(['slug' => $p['slug']], $p);
        }

        $superAdmin = Role::firstOrCreate(['name' => 'super_admin'], ['display_name' => 'Super Admin']);
        $superAdmin->permissions()->sync(Permission::pluck('id'));

        Role::firstOrCreate(['name' => 'customer'], ['display_name' => 'Customer']);
    }
}
```

- [ ] **Create CategorySeeder.php**

```php
<?php
namespace Database\Seeders;
use App\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $roots = ['Phòng khách', 'Phòng ngủ', 'Phòng ăn'];
        $children = [
            'Phòng khách' => ['Ghế sofa', 'Bàn trà', 'Kệ TV', 'Tủ kệ'],
            'Phòng ngủ'   => ['Giường ngủ', 'Tủ quần áo', 'Bàn đầu giường'],
            'Phòng ăn'    => ['Bàn ăn', 'Ghế ăn', 'Tủ bếp'],
        ];

        foreach ($roots as $rootName) {
            $root = Category::firstOrCreate(
                ['slug' => Str::slug($rootName)],
                ['name' => $rootName, 'parent_id' => null]
            );
            foreach ($children[$rootName] as $childName) {
                Category::firstOrCreate(
                    ['slug' => Str::slug($childName)],
                    ['name' => $childName, 'parent_id' => $root->id]
                );
            }
        }
    }
}
```

- [ ] **Update DatabaseSeeder.php**

```php
<?php
namespace Database\Seeders;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
            CategorySeeder::class,
        ]);
    }
}
```

- [ ] **Run fresh with seed**

```bash
docker compose exec app php artisan migrate:fresh --seed
docker compose exec app php artisan tinker --execute="echo App\Models\Category::count() . ' categories';"
# Expected: 13 categories (3 root + 10 children)
```

- [ ] **Commit**

```bash
git add src/database/seeders/
git commit -m "feat: add RolePermissionSeeder and CategorySeeder"
```

---

## Task 16: routes/api.php

**Files:**
- Modify: `src/routes/api.php`

- [ ] **Replace src/routes/api.php**

```php
<?php

use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\WishlistController;
use App\Http\Controllers\AddressController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\ReviewCommentController;
use App\Http\Controllers\RoomSceneController;
use App\Http\Controllers\ChatbotController;
use App\Http\Controllers\PaymentWebhookController;
use App\Http\Controllers\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Admin\ProductVariantController as AdminProductVariantController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\ReviewModerationController;
use App\Http\Controllers\Admin\VoucherController as AdminVoucherController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\HealthController;
use Illuminate\Support\Facades\Route;

// ─── Public ────────────────────────────────────────────────────────────────
Route::post('auth/register',        [RegisterController::class, 'store']);
Route::post('auth/login',           [LoginController::class, 'store']);
Route::post('auth/forgot-password', [PasswordResetController::class, 'sendLink']);
Route::post('auth/reset-password',  [PasswordResetController::class, 'reset']);
Route::post('auth/verify-email',    [EmailVerificationController::class, 'verify']);

Route::get('categories',            [CategoryController::class, 'index']);
Route::get('categories/{slug}',     [CategoryController::class, 'show']);
Route::get('products',              [ProductController::class, 'index']);
Route::get('products/{slug}',       [ProductController::class, 'show']);
Route::get('products/{slug}/reviews', [ReviewController::class, 'index']);

Route::get('room-scenes/share/{token}', [RoomSceneController::class, 'share']);

Route::post('webhooks/payment/payos',  [PaymentWebhookController::class, 'payos']);
Route::post('webhooks/payment/stripe', [PaymentWebhookController::class, 'stripe']);
Route::post('webhooks/cloudinary',     [PaymentWebhookController::class, 'cloudinary']);

// ─── Authed Customer ───────────────────────────────────────────────────────
Route::middleware(['auth:sanctum', 'verified'])->group(function () {
    Route::get('auth/me',       [LoginController::class, 'me']);
    Route::post('auth/logout',  [LogoutController::class, 'destroy']);

    Route::apiResource('addresses', AddressController::class)->except(['index', 'show']);
    Route::get('addresses',                      [AddressController::class, 'index']);
    Route::patch('addresses/{id}/default',       [AddressController::class, 'setDefault']);

    Route::get('cart',                           [CartController::class, 'show']);
    Route::post('cart/items',                    [CartController::class, 'addItem']);
    Route::patch('cart/items/{id}',              [CartController::class, 'updateItem']);
    Route::delete('cart/items/{id}',             [CartController::class, 'removeItem']);
    Route::post('cart/apply-voucher',            [CartController::class, 'applyVoucher']);

    Route::get('orders',                         [OrderController::class, 'index']);
    Route::post('orders',                        [OrderController::class, 'store']);
    Route::get('orders/{id}',                    [OrderController::class, 'show']);
    Route::post('orders/{id}/payment-session',   [OrderController::class, 'createPaymentSession']);
    Route::post('orders/{id}/cancel',            [OrderController::class, 'cancel']);

    Route::get('wishlist',                       [WishlistController::class, 'show']);
    Route::post('wishlist/items',                [WishlistController::class, 'addItem']);
    Route::delete('wishlist/items/{id}',         [WishlistController::class, 'removeItem']);
    Route::patch('wishlist/items/{id}',          [WishlistController::class, 'updateItem']);
    Route::post('wishlist/items/{id}/move-to-cart', [WishlistController::class, 'moveToCart']);

    Route::post('products/{id}/reviews',         [ReviewController::class, 'store']);
    Route::post('reviews/{id}/comments',         [ReviewCommentController::class, 'store']);

    Route::apiResource('room-scenes', RoomSceneController::class)->except(['index', 'show']);
    Route::get('room-scenes',                    [RoomSceneController::class, 'index']);
    Route::get('room-scenes/{id}',               [RoomSceneController::class, 'show']);
    Route::post('room-scenes/{id}/convert-to-order', [RoomSceneController::class, 'convertToOrder']);

    Route::post('ai/chat',                       [ChatbotController::class, 'chat']);
    Route::post('media/sign',                    [PaymentWebhookController::class, 'signMedia']);
});

// ─── Admin ─────────────────────────────────────────────────────────────────
Route::prefix('admin')->middleware(['auth:sanctum'])->group(function () {
    Route::middleware('check.permission:manage_categories')->group(function () {
        Route::apiResource('categories', AdminCategoryController::class);
    });
    Route::middleware('check.permission:manage_products')->group(function () {
        Route::apiResource('products', AdminProductController::class);
        Route::post('products/{id}/variants',    [AdminProductVariantController::class, 'store']);
        Route::patch('variants/{id}',            [AdminProductVariantController::class, 'update']);
    });
    Route::middleware('check.permission:manage_orders')->group(function () {
        Route::get('orders',                     [AdminOrderController::class, 'index']);
        Route::patch('orders/{id}/status',       [AdminOrderController::class, 'updateStatus']);
    });
    Route::middleware('check.permission:refund')->group(function () {
        Route::post('orders/{id}/refund',        [AdminOrderController::class, 'refund']);
    });
    Route::middleware('check.permission:moderate_reviews')->group(function () {
        Route::get('reviews',                    [ReviewModerationController::class, 'index']);
        Route::patch('reviews/{id}/approve',     [ReviewModerationController::class, 'approve']);
        Route::patch('reviews/{id}/reject',      [ReviewModerationController::class, 'reject']);
    });
    Route::middleware('check.permission:manage_vouchers')->group(function () {
        Route::apiResource('vouchers', AdminVoucherController::class);
    });
    Route::middleware('check.permission:manage_users')->group(function () {
        Route::get('users',                      [UserController::class, 'index']);
        Route::patch('users/{id}/roles',         [UserController::class, 'assignRoles']);
    });
    Route::middleware('check.permission:view_audit')->group(function () {
        Route::get('audit-logs',                 [AuditLogController::class, 'index']);
    });
    Route::middleware('check.permission:view_health')->group(function () {
        Route::get('health/deep',                [HealthController::class, 'deep']);
    });
});
```

- [ ] **Verify routes load**

```bash
docker compose exec app php artisan route:list --path=api 2>&1 | tail -5
# Expected: list of routes, no errors
```

- [ ] **Commit**

```bash
git add src/routes/api.php
git commit -m "feat: add full routes/api.php with ~65 endpoints"
```

---

## Task 17: Controller stubs

**Files:** Create 24 controller files

- [ ] **Create all controller directories**

```bash
mkdir -p src/app/Http/Controllers/Auth
mkdir -p src/app/Http/Controllers/Admin
```

- [ ] **Create base customer controllers** (one pattern, replicate for all)

`src/app/Http/Controllers/ProductController.php`:
```php
<?php
namespace App\Http\Controllers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        // TODO: inject ProductService, return ProductCollection
        return response()->json(['data' => []]);
    }

    public function show(string $slug): JsonResponse
    {
        // TODO: inject ProductService, return ProductResource
        return response()->json(['data' => []]);
    }
}
```

- [ ] **Create remaining customer controllers** (same stub pattern)

Create the following files, each with the same stub structure (namespace + class + empty methods returning `response()->json(['data' => []])`):

- `src/app/Http/Controllers/CategoryController.php` — methods: `index`, `show`
- `src/app/Http/Controllers/CartController.php` — methods: `show`, `addItem`, `updateItem`, `removeItem`, `applyVoucher`
- `src/app/Http/Controllers/OrderController.php` — methods: `index`, `store`, `show`, `createPaymentSession`, `cancel`
- `src/app/Http/Controllers/WishlistController.php` — methods: `show`, `addItem`, `removeItem`, `updateItem`, `moveToCart`
- `src/app/Http/Controllers/AddressController.php` — methods: `index`, `store`, `update`, `destroy`, `setDefault`
- `src/app/Http/Controllers/ReviewController.php` — methods: `index`, `store`
- `src/app/Http/Controllers/ReviewCommentController.php` — methods: `store`
- `src/app/Http/Controllers/RoomSceneController.php` — methods: `index`, `store`, `show`, `update`, `destroy`, `share`, `convertToOrder`
- `src/app/Http/Controllers/ChatbotController.php` — methods: `chat`
- `src/app/Http/Controllers/PaymentWebhookController.php` — methods: `payos`, `stripe`, `cloudinary`, `signMedia`
- `src/app/Http/Controllers/Auth/RegisterController.php` — methods: `store`
- `src/app/Http/Controllers/Auth/LoginController.php` — methods: `store`, `me`
- `src/app/Http/Controllers/Auth/LogoutController.php` — methods: `destroy`
- `src/app/Http/Controllers/Auth/PasswordResetController.php` — methods: `sendLink`, `reset`
- `src/app/Http/Controllers/Auth/EmailVerificationController.php` — methods: `verify`
- `src/app/Http/Controllers/Admin/CategoryController.php` — methods: `index`, `store`, `update`, `destroy`
- `src/app/Http/Controllers/Admin/ProductController.php` — methods: `index`, `store`, `update`, `destroy`
- `src/app/Http/Controllers/Admin/ProductVariantController.php` — methods: `store`, `update`
- `src/app/Http/Controllers/Admin/OrderController.php` — methods: `index`, `updateStatus`, `refund`
- `src/app/Http/Controllers/Admin/ReviewModerationController.php` — methods: `index`, `approve`, `reject`
- `src/app/Http/Controllers/Admin/VoucherController.php` — methods: `index`, `store`, `update`, `destroy`
- `src/app/Http/Controllers/Admin/AuditLogController.php` — methods: `index`
- `src/app/Http/Controllers/Admin/UserController.php` — methods: `index`, `assignRoles`
- `src/app/Http/Controllers/Admin/HealthController.php` — methods: `deep`

- [ ] **Verify route list resolves controllers**

```bash
docker compose exec app php artisan route:list --path=api/products 2>&1 | grep -v "^$"
# Expected: shows GET api/products and GET api/products/{slug}
```

- [ ] **Commit**

```bash
git add src/app/Http/Controllers/
git commit -m "feat: add 24 controller stubs"
```

---

## Task 18: FormRequest stubs

**Files:** Create 22 request files

- [ ] **Create representative request** (pattern for all)

`src/app/Http/Requests/Auth/RegisterRequest.php`:
```php
<?php
namespace App\Http\Requests\Auth;
use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'name'     => ['required', 'string', 'max:255'],
            'email'    => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:10', 'confirmed'],
        ];
    }
}
```

- [ ] **Create all other request stubs**

Create with `public function authorize(): bool { return true; }` and `public function rules(): array { return []; /* TODO */; }`:

- `src/app/Http/Requests/Auth/LoginRequest.php`
- `src/app/Http/Requests/Auth/ForgotPasswordRequest.php`
- `src/app/Http/Requests/Auth/ResetPasswordRequest.php`
- `src/app/Http/Requests/Address/StoreAddressRequest.php`
- `src/app/Http/Requests/Address/UpdateAddressRequest.php`
- `src/app/Http/Requests/Product/CreateProductRequest.php`
- `src/app/Http/Requests/Product/UpdateProductRequest.php`
- `src/app/Http/Requests/Cart/AddCartItemRequest.php`
- `src/app/Http/Requests/Cart/UpdateCartItemRequest.php`
- `src/app/Http/Requests/Cart/ApplyVoucherRequest.php`
- `src/app/Http/Requests/Order/CreateOrderRequest.php`
- `src/app/Http/Requests/Order/CreatePaymentSessionRequest.php`
- `src/app/Http/Requests/Voucher/StoreVoucherRequest.php`
- `src/app/Http/Requests/Review/StoreReviewRequest.php`
- `src/app/Http/Requests/Review/StoreReviewCommentRequest.php`
- `src/app/Http/Requests/RoomScene/StoreRoomSceneRequest.php`
- `src/app/Http/Requests/RoomScene/UpdateRoomSceneRequest.php`
- `src/app/Http/Requests/Wishlist/AddWishlistItemRequest.php`
- `src/app/Http/Requests/Chatbot/ChatRequest.php`
- `src/app/Http/Requests/Admin/UpdateOrderStatusRequest.php`
- `src/app/Http/Requests/Admin/AssignRolesRequest.php`
- `src/app/Http/Requests/Admin/RefundRequest.php`

- [ ] **Commit**

```bash
git add src/app/Http/Requests/
git commit -m "feat: add 22 FormRequest stubs with correct namespaces"
```

---

## Task 19: Resource stubs

**Files:** Create 22 resource files in `src/app/Http/Resources/`

- [ ] **Create representative resource**

`src/app/Http/Resources/ProductResource.php`:
```php
<?php
namespace App\Http\Resources;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'name'       => $this->name,
            'slug'       => $this->slug,
            'attributes' => $this->attributes,
            'status'     => $this->status,
            'category'   => new CategoryResource($this->whenLoaded('category')),
            'variants'   => ProductVariantResource::collection($this->whenLoaded('variants')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
```

- [ ] **Create remaining resource stubs** (same pattern — `toArray` returns `['id' => $this->id]` stub):

- `UserResource`, `CategoryResource`, `ProductVariantResource`
- `CartResource`, `CartItemResource`
- `OrderResource`, `OrderItemResource`
- `WishlistResource`, `WishlistItemResource`
- `AddressResource`, `PaymentResource`, `VoucherResource`
- `ReviewResource`, `ReviewCommentResource`
- `RoomSceneResource`, `RoomSceneItemResource`
- `AuditLogResource`

Create collection classes (extend `ResourceCollection`):
- `ProductCollection`, `OrderCollection`, `ReviewCollection`

- [ ] **Commit**

```bash
git add src/app/Http/Resources/
git commit -m "feat: add 22 Resource stubs"
```

---

## Task 20: DTOs

**Files:** Create 6 DTO files in `src/app/DTOs/`

- [ ] **Create all DTOs**

`src/app/DTOs/ProductFilterDTO.php`:
```php
<?php
namespace App\DTOs;
final readonly class ProductFilterDTO
{
    public function __construct(
        public ?string $category    = null,
        public ?string $brand       = null,
        public ?string $woodType    = null,
        public ?float  $priceMin    = null,
        public ?float  $priceMax    = null,
        public string  $sort        = '-created_at',
        public ?string $cursor      = null,
        public int     $limit       = 20,
    ) {}

    public static function fromRequest(\Illuminate\Http\Request $r): self
    {
        return new self(
            category: $r->input('filter.category'),
            brand:    $r->input('filter.brand'),
            woodType: $r->input('filter.wood_type'),
            priceMin: $r->input('filter.price_min'),
            priceMax: $r->input('filter.price_max'),
            sort:     $r->input('sort', '-created_at'),
            cursor:   $r->input('cursor'),
            limit:    min((int) $r->input('limit', 20), 100),
        );
    }
}
```

`src/app/DTOs/CartItemDTO.php`:
```php
<?php
namespace App\DTOs;
final readonly class CartItemDTO
{
    public function __construct(
        public int $variantId,
        public int $quantity,
    ) {}
}
```

`src/app/DTOs/OrderCreateDTO.php`:
```php
<?php
namespace App\DTOs;
final readonly class OrderCreateDTO
{
    public function __construct(
        public int    $addressId,
        public ?string $voucherCode,
        public string  $source,      // 'cart' | 'scene'
        public ?int    $sceneId = null,
    ) {}
}
```

`src/app/DTOs/VoucherApplyDTO.php`:
```php
<?php
namespace App\DTOs;
final readonly class VoucherApplyDTO
{
    public function __construct(
        public string $code,
        public float  $subtotal,
    ) {}
}
```

`src/app/DTOs/EmbeddingChunkDTO.php`:
```php
<?php
namespace App\DTOs;
final readonly class EmbeddingChunkDTO
{
    public function __construct(
        public string $entityType,
        public int    $entityId,
        public int    $chunkIndex,
        public string $content,
        public array  $vector,       // float[]
        public string $modelVersion,
    ) {}
}
```

`src/app/DTOs/ChatbotQueryDTO.php`:
```php
<?php
namespace App\DTOs;
final readonly class ChatbotQueryDTO
{
    public function __construct(
        public string $query,       // max 500 chars
        public string $sessionId,
    ) {}
}
```

- [ ] **Commit**

```bash
git add src/app/DTOs/
git commit -m "feat: add 6 final readonly DTOs"
```

---

## Task 21: Actions

**Files:** Create 8 action files in `src/app/Actions/`

- [ ] **Create ReserveInventory.php** (full implementation — this is critical)

```php
<?php
namespace App\Actions;
use App\Exceptions\InsufficientStockException;
use Illuminate\Support\Facades\DB;

class ReserveInventory
{
    public function execute(int $variantId, int $quantity): void
    {
        $affected = DB::update(
            'UPDATE product_variants SET reserved_quantity = reserved_quantity + ? WHERE id = ? AND stock_quantity - reserved_quantity >= ?',
            [$quantity, $variantId, $quantity]
        );

        if ($affected === 0) {
            $row = DB::selectOne('SELECT stock_quantity, reserved_quantity FROM product_variants WHERE id = ?', [$variantId]);
            $available = $row ? ($row->stock_quantity - $row->reserved_quantity) : 0;
            throw new InsufficientStockException($variantId, $quantity, $available);
        }
    }
}
```

- [ ] **Create ReleaseInventory.php**

```php
<?php
namespace App\Actions;
use Illuminate\Support\Facades\DB;

class ReleaseInventory
{
    public function execute(int $variantId, int $quantity): void
    {
        DB::update(
            'UPDATE product_variants SET reserved_quantity = GREATEST(0, reserved_quantity - ?) WHERE id = ?',
            [$quantity, $variantId]
        );
    }
}
```

- [ ] **Create ApplyVoucher.php**

```php
<?php
namespace App\Actions;
use App\Exceptions\VoucherExhaustedException;
use App\Exceptions\VoucherNotApplicableException;
use App\Models\Voucher;
use App\Enums\VoucherType;
use Illuminate\Support\Facades\DB;

class ApplyVoucher
{
    public function execute(string $code, float $subtotal, int $userId): array
    {
        $voucher = Voucher::where('code', $code)->active()->first();
        if (! $voucher) throw new VoucherNotApplicableException('Mã giảm giá không tồn tại hoặc đã hết hạn.');
        if ($subtotal < $voucher->min_order_value) throw new VoucherNotApplicableException('Đơn hàng chưa đạt giá trị tối thiểu để áp dụng mã.');
        if ($voucher->expires_at && $voucher->expires_at->isPast()) throw new VoucherNotApplicableException('Mã giảm giá đã hết hạn.');

        $perUserCount = $voucher->usages()->where('user_id', $userId)->count();
        if ($perUserCount >= $voucher->max_usage_per_user) throw new VoucherNotApplicableException('Bạn đã dùng hết lượt của mã này.');

        $affected = DB::update(
            'UPDATE vouchers SET current_usage = current_usage + 1 WHERE id = ? AND current_usage < max_usage_total',
            [$voucher->id]
        );
        if ($affected === 0) throw new VoucherExhaustedException();

        $discount = $voucher->type === VoucherType::Percentage
            ? min($subtotal * $voucher->value / 100, $voucher->max_discount ?? PHP_INT_MAX)
            : $voucher->value;

        return ['voucher_id' => $voucher->id, 'discount_amount' => round($discount, 2)];
    }
}
```

- [ ] **Create remaining Action stubs**

`src/app/Actions/SnapshotOrderData.php` — stub: `public function execute(...): void { /* TODO */ }`
`src/app/Actions/CreateOrderFromScene.php` — stub
`src/app/Actions/GenerateEmbedding.php` — stub: `public function execute(string $text): array { /* TODO: call OpenAI */ return []; }`
`src/app/Actions/ProcessOutboxEvents.php` — stub
`src/app/Actions/ReleaseExpiredReservations.php` — stub

- [ ] **Commit**

```bash
git add src/app/Actions/
git commit -m "feat: add 8 actions (ReserveInventory + ApplyVoucher fully implemented)"
```

---

## Task 22: Services

**Files:** Create 15 service stubs in `src/app/Services/`

- [ ] **Create all service stubs**

Each service has constructor injection (empty for now) and method stubs. Representative:

`src/app/Services/CartService.php`:
```php
<?php
namespace App\Services;
use App\Models\Cart;
use App\Models\User;

class CartService
{
    public function getOrCreate(User $user): Cart
    {
        // TODO: implement
        return Cart::firstOrCreate(['user_id' => $user->id]);
    }

    public function addItem(User $user, int $variantId, int $quantity): Cart { /* TODO */ return $this->getOrCreate($user); }
    public function updateItem(int $cartItemId, int $quantity, User $user): void { /* TODO */ }
    public function removeItem(int $cartItemId, User $user): void { /* TODO */ }
    public function applyVoucher(User $user, string $code): array { /* TODO */ return []; }
    public function clearAfterCheckout(Cart $cart): void { /* TODO */ }
}
```

Create stubs for all remaining 14 services:
`AuthService`, `ProductService`, `CategoryService`, `WishlistService`, `OrderService`, `PaymentService`, `VoucherService`, `ReviewService`, `ReviewCommentService`, `RoomSceneService`, `ChatbotService`, `EmbeddingService`, `CloudinaryService`, `AddressService`, `AuditLogService`

- [ ] **Commit**

```bash
git add src/app/Services/
git commit -m "feat: add 15 service stubs"
```

---

## Task 23: Observers, Events, Listeners

**Files:** 4 observers, 5 events, 5 listeners

- [ ] **Create ProductObserver.php**

```php
<?php
namespace App\Observers;
use App\Models\Product;
use App\Models\OutboxEvent;
use App\Enums\EventType;

class ProductObserver
{
    public function updated(Product $product): void
    {
        if ($product->wasChanged(['name', 'description', 'attributes'])) {
            OutboxEvent::create([
                'entity_type' => 'product',
                'entity_id'   => $product->id,
                'event_type'  => EventType::Updated->value,
            ]);
        }
    }
}
```

- [ ] **Create ReviewObserver.php**

```php
<?php
namespace App\Observers;
use App\Models\Review;
use App\Models\OutboxEvent;
use App\Enums\ReviewStatus;
use App\Enums\EventType;

class ReviewObserver
{
    public function updated(Review $review): void
    {
        if ($review->wasChanged('status') && $review->status === ReviewStatus::Approved) {
            OutboxEvent::create([
                'entity_type' => 'review',
                'entity_id'   => $review->id,
                'event_type'  => EventType::Updated->value,
            ]);
        }
    }
}
```

- [ ] **Create OrderObserver.php**

```php
<?php
namespace App\Observers;
use App\Models\Order;
use App\Enums\OrderStatus;
use App\Events\OrderPaid;

class OrderObserver
{
    public function updated(Order $order): void
    {
        if ($order->wasChanged('status') && $order->status === OrderStatus::Paid) {
            OrderPaid::dispatch($order);
        }
    }
}
```

- [ ] **Create ProductVariantObserver.php**

```php
<?php
namespace App\Observers;
use App\Models\ProductVariant;
use App\Events\VariantRestocked;

class ProductVariantObserver
{
    public function updated(ProductVariant $variant): void
    {
        if ($variant->wasChanged('stock_quantity')) {
            $wasZero = ($variant->getOriginal('stock_quantity') - $variant->getOriginal('reserved_quantity')) <= 0;
            $nowPositive = ($variant->stock_quantity - $variant->reserved_quantity) > 0;
            if ($wasZero && $nowPositive) {
                VariantRestocked::dispatch($variant);
            }
        }
    }
}
```

- [ ] **Create Event stubs**

`src/app/Events/OrderPlaced.php`:
```php
<?php
namespace App\Events;
use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class OrderPlaced
{
    use Dispatchable, SerializesModels;
    public function __construct(public readonly Order $order) {}
}
```

Create same pattern for: `OrderPaid`, `PaymentFailed`, `ReviewSubmitted`, `VariantRestocked` (with respective model parameters: `Order`, `Order`, `Order`, `ProductVariant`).

- [ ] **Create Listener stubs**

`src/app/Listeners/SendOrderConfirmation.php`:
```php
<?php
namespace App\Listeners;
use App\Events\OrderPlaced;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendOrderConfirmation implements ShouldQueue
{
    public function handle(OrderPlaced $event): void
    {
        // TODO: dispatch SendOrderConfirmationJob
    }
}
```

Create same pattern for: `SendOrderPaidNotification` (handles `OrderPaid`), `SendPaymentFailedNotification` (handles `PaymentFailed`), `NotifyAdminNewReview` (handles `ReviewSubmitted`), `SendRestockNotifications` (handles `VariantRestocked`).

- [ ] **Register observers in AppServiceProvider**

`src/app/Providers/AppServiceProvider.php`:
```php
<?php
namespace App\Providers;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Observers\OrderObserver;
use App\Observers\ProductObserver;
use App\Observers\ProductVariantObserver;
use App\Observers\ReviewObserver;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Product::observe(ProductObserver::class);
        ProductVariant::observe(ProductVariantObserver::class);
        Review::observe(ReviewObserver::class);
        Order::observe(OrderObserver::class);
    }
}
```

- [ ] **Commit**

```bash
git add src/app/Observers/ src/app/Events/ src/app/Listeners/ src/app/Providers/
git commit -m "feat: add 4 observers, 5 events, 5 listeners, register in AppServiceProvider"
```

---

## Task 24: Jobs, Notifications, Policies, Commands

- [ ] **Create Job stubs** in `src/app/Jobs/`

`src/app/Jobs/ProcessEmbeddingJob.php`:
```php
<?php
namespace App\Jobs;
use App\Actions\ProcessOutboxEvents;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessEmbeddingJob implements ShouldQueue
{
    use Queueable;
    public function handle(ProcessOutboxEvents $action): void { $action->execute(); }
}
```

Create stubs for: `ReleaseExpiredReservationsJob`, `SendOrderConfirmationJob`, `CleanupAbandonedCartsJob`, `CleanupOutboxEventsJob`

- [ ] **Create Notification stubs** in `src/app/Notifications/`

`src/app/Notifications/OrderConfirmedNotification.php`:
```php
<?php
namespace App\Notifications;
use App\Models\Order;
use Illuminate\Notifications\Notification;
use Illuminate\Notifications\Messages\MailMessage;

class OrderConfirmedNotification extends Notification
{
    public function __construct(public readonly Order $order) {}
    public function via(object $notifiable): array { return ['mail']; }
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Đơn hàng của bạn đã được xác nhận')->line('TODO: implement');
    }
}
```

Create stubs for: `PaymentFailedNotification`, `ReviewApprovedNotification`, `RestockNotification`

- [ ] **Create Policy files** in `src/app/Policies/`

`src/app/Policies/OrderPolicy.php`:
```php
<?php
namespace App\Policies;
use App\Models\Order;
use App\Models\User;
use App\Enums\OrderStatus;

class OrderPolicy
{
    public function view(User $user, Order $order): bool   { return $user->id === $order->user_id; }
    public function cancel(User $user, Order $order): bool { return $user->id === $order->user_id && $order->status === OrderStatus::PendingPayment; }
    public function createPaymentSession(User $user, Order $order): bool { return $user->id === $order->user_id && $order->status === OrderStatus::PendingPayment; }
}
```

`src/app/Policies/AddressPolicy.php`:
```php
<?php
namespace App\Policies;
use App\Models\Address;
use App\Models\User;

class AddressPolicy
{
    public function update(User $user, Address $address): bool { return $user->id === $address->user_id; }
    public function delete(User $user, Address $address): bool { return $user->id === $address->user_id; }
}
```

Create stubs for: `ReviewPolicy`, `ReviewCommentPolicy`, `RoomScenePolicy`, `WishlistItemPolicy`

- [ ] **Create Console Commands** in `src/app/Console/Commands/`

`src/app/Console/Commands/ProcessOutboxCommand.php`:
```php
<?php
namespace App\Console\Commands;
use App\Actions\ProcessOutboxEvents;
use Illuminate\Console\Command;

class ProcessOutboxCommand extends Command
{
    protected $signature   = 'process:outbox';
    protected $description = 'Process pending outbox events for embedding sync';

    public function handle(ProcessOutboxEvents $action): void
    {
        $this->info('Processing outbox events...');
        $action->execute();
        $this->info('Done.');
    }
}
```

`src/app/Console/Commands/ReleaseExpiredReservationsCommand.php`:
```php
<?php
namespace App\Console\Commands;
use App\Actions\ReleaseExpiredReservations;
use Illuminate\Console\Command;

class ReleaseExpiredReservationsCommand extends Command
{
    protected $signature   = 'release:expired-reservations';
    protected $description = 'Cancel orders pending_payment > 30min and release reserved stock';

    public function handle(ReleaseExpiredReservations $action): void
    {
        $this->info('Releasing expired reservations...');
        $action->execute();
        $this->info('Done.');
    }
}
```

- [ ] **Register scheduler in routes/console.php**

`src/routes/console.php`:
```php
<?php
use Illuminate\Support\Facades\Schedule;

Schedule::command('process:outbox')->everyMinute();
Schedule::command('release:expired-reservations')->everyFiveMinutes();
Schedule::command('queue:prune-failed')->daily();
```

- [ ] **Commit**

```bash
git add src/app/Jobs/ src/app/Notifications/ src/app/Policies/ src/app/Console/ src/routes/console.php
git commit -m "feat: add jobs, notifications, policies, console commands, scheduler"
```

---

## Task 25: Teammate Onboarding Doc

**Files:**
- Create: `docs/codebase-guide.md`

- [ ] **Create docs/codebase-guide.md**

```markdown
# Nestify — Codebase Guide

> Đọc file này trước khi touch bất kỳ code nào. Mục tiêu: sau 15 phút bạn biết chỗ nào để đọc/sửa cho bất kỳ task nào.

---

## Directory Tree

\`\`\`
src/
├── app/
│   ├── Actions/          ← Atomic operations. Mỗi class 1 việc. Có execute().
│   ├── Console/Commands/ ← Artisan commands. Thin wrappers gọi Action.
│   ├── DTOs/             ← Typed data between layers. final readonly class.
│   ├── Enums/            ← PHP 8.3 backed enums. String values = DB values.
│   ├── Events/           ← Domain events (OrderPlaced, OrderPaid...).
│   ├── Exceptions/       ← Domain exceptions. Mapped → JSON trong bootstrap/app.php.
│   ├── Http/
│   │   ├── Controllers/  ← Accept request → delegate Service → return Resource.
│   │   │   ├── Admin/    ← Admin endpoints /api/admin/*
│   │   │   └── Auth/     ← Auth endpoints /api/auth/*
│   │   ├── Middleware/   ← ForceJsonResponse, CheckPermission, EnsureEmailVerified.
│   │   ├── Requests/     ← FormRequest per domain. Validation + authorization.
│   │   └── Resources/    ← JsonResource. Transform Model → API shape.
│   ├── Jobs/             ← Queue jobs. Phải idempotent (retry-safe).
│   ├── Listeners/        ← Xử lý Event. dispatch Job, không chứa logic.
│   ├── Models/           ← Eloquent. Relationships, scopes, casts. Không có business logic.
│   ├── Notifications/    ← Mail notifications.
│   ├── Observers/        ← Model lifecycle hooks → side effects (outbox, events).
│   ├── Policies/         ← Resource ownership checks. Dùng $this->authorize() trong Controller.
│   ├── Providers/        ← AppServiceProvider: register Observers.
│   └── Services/         ← Business logic per domain. Orchestrate Actions + Models.
├── bootstrap/app.php     ← Laravel 13 config: routing, middleware aliases, exception handler.
├── config/               ← payment.php, openai.php, cloudinary.php (custom). Đọc từ .env.
├── database/
│   ├── migrations/       ← 28 files. Thứ tự quan trọng (FK dependencies).
│   ├── factories/        ← Model factories cho testing.
│   └── seeders/          ← RolePermissionSeeder, CategorySeeder.
└── routes/
    ├── api.php           ← ~65 endpoints. 3 groups: public / authed / admin.
    └── console.php       ← Scheduler (cron-like).
\`\`\`

---

## Request Flow — end-to-end example

**POST /api/orders** (tạo đơn hàng từ giỏ hàng):

\`\`\`
routes/api.php
  → middleware: auth:sanctum + verified
  → OrderController::store(CreateOrderRequest $request)
      validate: address_id, voucher_code, source
      $dto = OrderCreateDTO::fromRequest($request)
      $order = app(OrderService::class)->create($dto, $request->user())
      return new OrderResource($order)

OrderService::create()
  → DB::transaction()
      → ReserveInventory::execute() per cart item    [Action]
      → ApplyVoucher::execute()                       [Action]
      → SnapshotOrderData::execute()                  [Action]
      → OrderPlaced::dispatch($order)                 [Event]
      → return $order

Observer (async, same transaction):
  OrderObserver::updated() → when status→paid → OrderPaid::dispatch()

Listener (queued):
  SendOrderConfirmation::handle(OrderPlaced) → SendOrderConfirmationJob
\`\`\`

---

## Layer Rules

| Layer | Làm | Không làm |
|---|---|---|
| Controller | Validate + delegate + return Resource | Business logic, DB queries, external calls |
| Service | Orchestrate Actions + Models | Gọi Service khác, biết về HTTP/Request/Response |
| Action | 1 operation atomic | Gọi Service, có state |
| Model | Relationships, scopes, casts | Dispatch Event, gọi Service |
| Observer | Detect side effect trigger | Xử lý side effect trực tiếp — dispatch Job/Event |
| Job | Idempotent background work | Non-idempotent operations |

---

## Naming Conventions

| Loại | Convention | Ví dụ |
|---|---|---|
| Service method | verb + noun | `create`, `updateStatus`, `getOrCreate` |
| Action class | VerbNoun | `ReserveInventory`, `ApplyVoucher` |
| DTO class | NounDTO | `OrderCreateDTO`, `CartItemDTO` |
| Event class | NounVerbed | `OrderPlaced`, `ReviewSubmitted` |
| Listener class | VerbNounNotification | `SendOrderConfirmation` |
| Job class | VerbNounJob | `ProcessEmbeddingJob` |
| Exception | NounException | `InsufficientStockException` |
| Policy | NounPolicy | `OrderPolicy` |
| Enum case | PascalCase | `OrderStatus::PendingPayment` |

---

## RBAC — How permissions work

1. `users` ↔ `roles` (many-to-many via `user_role`)
2. `roles` ↔ `permissions` (many-to-many via `role_permission`)
3. Middleware `check.permission:<slug>` → queries `CheckPermission.php`
4. Seed permissions in `RolePermissionSeeder.php`

Slugs: `manage_categories`, `manage_products`, `manage_orders`, `manage_vouchers`, `manage_users`, `moderate_reviews`, `view_audit`, `view_health`, `refund`

---

## Database — Key patterns

- **Atomic inventory**: `UPDATE product_variants SET reserved_quantity = reserved_quantity + ? WHERE id = ? AND stock_quantity - reserved_quantity >= ?` — affected rows = 0 → throw exception.
- **Snapshot**: `order_items.variant_snapshot` JSONB — immutable record của variant lúc mua.
- **Outbox**: Observer ghi `outbox_events` cùng transaction với entity change. Scheduler poll và generate embedding.
- **Vector search**: `SELECT * FROM embeddings ORDER BY embedding <=> $1::vector LIMIT 20`
- **Soft state**: `status = 'archived'`, không dùng `deleted_at`.

---

## Environment setup

\`\`\`bash
make up       # start containers
make fresh    # drop + migrate + seed
make test     # run Pest tests
make lint     # Pint check
make shell    # bash in app container
\`\`\`

Mailpit UI: http://localhost:8025
API: http://localhost:8080/api/health
```

- [ ] **Commit**

```bash
git add docs/codebase-guide.md
git commit -m "docs: add codebase-guide.md for teammate onboarding"
```

---

## Task 26: Final verification

- [ ] **Run full fresh migration + seed**

```bash
docker compose exec app php artisan migrate:fresh --seed
```

Expected: No errors. 28 tables created.

- [ ] **Check health endpoint**

```bash
curl http://localhost:8080/api/health
# Expected: {"status":"ok"} or similar
```

- [ ] **Verify ForceJsonResponse middleware**

```bash
curl http://localhost:8080/api/nonexistent
# Expected: {"error":{"code":"NOT_FOUND",...}} — JSON, not HTML
```

- [ ] **Verify auth route returns 401 JSON**

```bash
curl -X GET http://localhost:8080/api/auth/me
# Expected: {"error":{"code":"UNAUTHENTICATED","message":"..."}}
```

- [ ] **Verify route count**

```bash
docker compose exec app php artisan route:list --path=api 2>&1 | grep -c "GET\|POST\|PATCH\|DELETE\|PUT"
# Expected: ~65
```

- [ ] **Final commit**

```bash
git add -A
git commit -m "feat: complete dev environment bootstrap — 210 skeleton files, 28 migrations, Docker running"
```

---

## Summary

| What | Count |
|---|---|
| Docker services | 5 (app, nginx, db, redis, mailpit) |
| Migrations | 28 |
| Models | 27 |
| Enums | 9 |
| Exceptions | 6 |
| Middleware | 3 |
| Config files | 3 |
| Controllers | 24 |
| FormRequests | 22 |
| Resources | 22 |
| Routes | ~65 |
| Services | 15 |
| Actions | 8 (2 fully implemented) |
| DTOs | 6 |
| Observers | 4 |
| Events + Listeners | 10 |
| Jobs | 5 |
| Notifications | 4 |
| Policies | 6 |
| Console Commands | 2 |
| Docs | 1 (codebase-guide.md) |
