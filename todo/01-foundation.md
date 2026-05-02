# 01 — Foundation: Migrations + Models + RBAC

## Overview

> **Phụ thuộc:** Không có — đây là task đầu tiên.
> **Complexity:** L — nhiều file nhưng không có business logic phức tạp.
> **Unblocks:** Tất cả các domain khác.

## Response contract

Domain này không expose API endpoints. Nó tạo DB schema và Models mà tất cả domain khác dùng.

---

## Artisan setup commands

```bash
# Enable pgvector extension trước tất cả
php artisan make:migration enable_vector_extension

# Auth & RBAC
php artisan make:model User -m
php artisan make:model Role -m
php artisan make:model Permission -m
php artisan make:migration create_role_permission_table
php artisan make:migration create_user_role_table

# Address
php artisan make:model Address -m

# Catalog
php artisan make:model Category -m
php artisan make:model Product -m
php artisan make:model ProductVariant -m
php artisan make:model ProductMedia -m

# Cart
php artisan make:model Cart -m
php artisan make:model CartItem -m

# Order
php artisan make:model Order -m
php artisan make:model OrderItem -m
php artisan make:model OrderShippingAddress -m

# Payment
php artisan make:model Payment -m

# Voucher
php artisan make:model Voucher -m
php artisan make:model VoucherUsage -m

# Review
php artisan make:model Review -m
php artisan make:model ReviewComment -m

# 3D Planner
php artisan make:model RoomScene -m
php artisan make:model RoomSceneItem -m

# AI/RAG
php artisan make:model OutboxEvent -m
php artisan make:model Embedding -m

# System
php artisan make:model AuditLog -m

# Seeders
php artisan make:seeder RolePermissionSeeder
php artisan make:seeder AdminUserSeeder
```

---

## Layer checklist

### Migration: enable_vector_extension

**Tại sao:** pgvector extension phải bật trước khi dùng `vector(1536)` column ở `embeddings`. Đây là migration số 1.

**Cách làm:**
```php
public function up(): void
{
    DB::statement('CREATE EXTENSION IF NOT EXISTS vector');
}

public function down(): void
{
    // Không drop — có thể ảnh hưởng extension dùng chung
}
```

**Kết quả hoàn thành:**
- [ ] Migration chạy thành công: `php artisan migrate`
- [ ] Không dùng tên `pgvector` — đúng tên là `vector`

**Optimize:** `IF NOT EXISTS` để migration idempotent — re-run không báo lỗi.

---

### Migration: users table

**Tại sao:** Bảng trung tâm cho auth. Mọi bảng khác FK về `users.id`.

**Cách làm:**
```php
Schema::create('users', function (Blueprint $table) {
    $table->id();
    $table->string('name');
    $table->string('email')->unique();
    $table->string('password');
    $table->string('status')->default('active'); // active | archived
    $table->timestamp('email_verified_at')->nullable();
    $table->rememberToken();
    $table->timestamps();
});
```

**Kết quả hoàn thành:**
- [ ] `email` UNIQUE constraint
- [ ] `status` column (không dùng `deleted_at` — soft delete bằng status)
- [ ] `email_verified_at` nullable

**Optimize:** Không thêm index trên `password` — không bao giờ query theo password.

---

### Migration: roles, permissions, pivot tables

**Artisan:** `php artisan make:migration create_roles_table` (3 migrations)

**Tại sao:** RBAC cần 4 bảng: roles, permissions, và 2 pivot tables. Tách ra để dễ rollback từng bảng.

**Cách làm:**
```php
// roles
Schema::create('roles', function (Blueprint $table) {
    $table->id();
    $table->string('name')->unique();  // admin, staff, customer
    $table->string('display_name');
    $table->timestamps();
});

// permissions
Schema::create('permissions', function (Blueprint $table) {
    $table->id();
    $table->string('slug')->unique();  // manage_products, manage_orders...
    $table->string('description');
    $table->timestamps();
});

// role_permission
Schema::create('role_permission', function (Blueprint $table) {
    $table->foreignId('role_id')->constrained()->cascadeOnDelete();
    $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
    $table->primary(['role_id', 'permission_id']);
});

// user_role
Schema::create('user_role', function (Blueprint $table) {
    $table->foreignId('user_id')->constrained()->cascadeOnDelete();
    $table->foreignId('role_id')->constrained()->cascadeOnDelete();
    $table->primary(['user_id', 'role_id']);
});
```

**Kết quả hoàn thành:**
- [ ] Composite primary key trên pivot tables
- [ ] `cascadeOnDelete` trên pivot — xóa user/role thì pivot xóa theo

**Optimize:** Composite primary key trên pivot — không cần id column, tiết kiệm index.

---

### Migration: products table

**Artisan:** Đã tạo khi `make:model Product -m`

**Tại sao:** `search_vector` GENERATED ALWAYS AS tự update — không cần trigger hay Observer để sync.

**Cách làm:**
```php
Schema::create('products', function (Blueprint $table) {
    $table->id();
    $table->foreignId('category_id')->constrained()->restrictOnDelete();
    $table->string('name');
    $table->string('slug')->unique();
    $table->text('description')->nullable();
    $table->decimal('base_price', 15, 2);
    $table->jsonb('attributes')->default('{}');
    $table->string('status')->default('active');
    $table->timestamps();
});

DB::statement("ALTER TABLE products ADD COLUMN search_vector tsvector GENERATED ALWAYS AS (to_tsvector('simple', coalesce(name,'') || ' ' || coalesce(description,''))) STORED");
DB::statement('CREATE INDEX products_attributes_gin ON products USING GIN (attributes)');
DB::statement('CREATE INDEX products_search_vector_gin ON products USING GIN (search_vector)');
```

**Kết quả hoàn thành:**
- [ ] `search_vector` GENERATED ALWAYS AS (tự update khi name/description thay đổi)
- [ ] GIN index cho cả `attributes` và `search_vector`
- [ ] `restrictOnDelete` — không xóa category có products

**Optimize:** GIN index cho JSONB và tsvector — B-tree không support array/text search.

---

### Migration: product_variants table

**Artisan:** Đã tạo khi `make:model ProductVariant -m`

**Tại sao:** CHECK constraint `reserved_quantity <= stock_quantity` enforce ở DB — không chỉ application.

**Cách làm:**
```php
Schema::create('product_variants', function (Blueprint $table) {
    $table->id();
    $table->foreignId('product_id')->constrained()->cascadeOnDelete();
    $table->string('sku')->unique();
    $table->decimal('price', 15, 2);
    $table->jsonb('attributes')->default('{}');  // color, material, size
    $table->unsignedInteger('stock_quantity')->default(0);
    $table->unsignedInteger('reserved_quantity')->default(0);
    $table->string('model_3d_url')->nullable();  // Cloudinary .glb URL
    $table->string('status')->default('active');
    $table->timestamps();
});

DB::statement('ALTER TABLE product_variants ADD CONSTRAINT reserved_lte_stock CHECK (reserved_quantity <= stock_quantity)');
DB::statement('CREATE INDEX product_variants_attributes_gin ON product_variants USING GIN (attributes)');
```

**Kết quả hoàn thành:**
- [ ] CHECK constraint `reserved_quantity <= stock_quantity` — enforce ở DB level
- [ ] `sku` UNIQUE

**Optimize:** GIN index trên `attributes` JSONB cho filter theo color/material.

---

### Migration: orders table

**Artisan:** Đã tạo khi `make:model Order -m`

**Tại sao:** `voucher_id` nullable + nullOnDelete — voucher archived không làm mất order history.

**Cách làm:**
```php
Schema::create('orders', function (Blueprint $table) {
    $table->id();
    $table->foreignId('user_id')->constrained()->restrictOnDelete();
    $table->foreignId('voucher_id')->nullable()->constrained()->nullOnDelete();
    $table->string('status')->default('pending_payment');
    // pending_payment → paid → processing → shipped → delivered | cancelled
    $table->decimal('subtotal', 15, 2);
    $table->decimal('discount_amount', 15, 2)->default(0);
    $table->decimal('total', 15, 2);
    $table->timestamps();

    $table->index(['user_id', 'status']);
    $table->index('status');
});
```

**Kết quả hoàn thành:**
- [ ] `voucher_id` nullable + `nullOnDelete` — voucher archived không ảnh hưởng order cũ
- [ ] `subtotal`, `discount_amount`, `total` precomputed tại thời điểm đặt

**Optimize:** Composite index `(user_id, status)` — query "orders của user X với status Y" rất phổ biến.

---

### Migration: order_items table

**Artisan:** Đã tạo khi `make:model OrderItem -m`

**Tại sao:** `variant_snapshot` JSONB NOT NULL — bất biến sau khi tạo. Dù product rename hay delete, order item vẫn đúng.

**Cách làm:**
```php
Schema::create('order_items', function (Blueprint $table) {
    $table->id();
    $table->foreignId('order_id')->constrained()->cascadeOnDelete();
    $table->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
    $table->jsonb('variant_snapshot'); // KHÔNG nullable — phải có snapshot
    $table->decimal('unit_price', 15, 2);
    $table->unsignedInteger('quantity');
    $table->decimal('subtotal', 15, 2);
    $table->timestamps();
});
```

**Kết quả hoàn thành:**
- [ ] `variant_snapshot` JSONB NOT NULL — lưu full thông tin variant tại thời điểm mua
- [ ] `variant_id` nullable + nullOnDelete — variant bị xóa không ảnh hưởng order history

**Optimize:** `variant_id` nullable (nullOnDelete) — variant bị xóa không ảnh hưởng order history.

---

### Migration: payments table

**Artisan:** Đã tạo khi `make:model Payment -m`

**Tại sao:** `gateway_transaction_id` UNIQUE là idempotency key — gateway retry cùng callback không tạo duplicate payment.

**Cách làm:**
```php
Schema::create('payments', function (Blueprint $table) {
    $table->id();
    $table->foreignId('order_id')->constrained()->restrictOnDelete();
    $table->string('gateway'); // payos | stripe
    $table->string('gateway_transaction_id')->unique(); // idempotency key
    $table->string('status')->default('pending'); // pending | success | failed | refunded
    $table->decimal('amount', 15, 2);
    $table->jsonb('gateway_response')->nullable();
    $table->timestamps();
});
```

**Kết quả hoàn thành:**
- [ ] `gateway_transaction_id` UNIQUE — ngăn duplicate payment từ retry callback

**Optimize:** Index trên `order_id` — query "payments của order X" là thường xuyên.

---

### Migration: embeddings table

**Artisan:** Đã tạo khi `make:model Embedding -m`

**Tại sao:** HNSW index nhanh hơn IVFFlat cho dataset nhỏ-medium — không cần train trước.

**Cách làm:**
```php
Schema::create('embeddings', function (Blueprint $table) {
    $table->id();
    $table->string('entity_type'); // product | review
    $table->unsignedBigInteger('entity_id');
    $table->unsignedSmallInteger('chunk_index')->default(0);
    $table->text('chunk_text');
    $table->timestamps();
    $table->unique(['entity_type', 'entity_id', 'chunk_index']);
});

// vector column cần raw statement (Blueprint chưa support)
DB::statement('ALTER TABLE embeddings ADD COLUMN embedding vector(1536)');
// HNSW index cho similarity search
DB::statement('CREATE INDEX embeddings_hnsw ON embeddings USING hnsw (embedding vector_cosine_ops)');
```

**Kết quả hoàn thành:**
- [ ] `vector(1536)` — dimensions của `text-embedding-3-small`
- [ ] HNSW index với `vector_cosine_ops`
- [ ] UNIQUE `(entity_type, entity_id, chunk_index)` — upsert an toàn

**Optimize:** UNIQUE `(entity_type, entity_id, chunk_index)` cho phép upsert — re-index không tạo duplicate.

---

### Model: User

**Artisan:** Đã tạo khi `make:model User -m` (modify file có sẵn)

**Tại sao:** `HasApiTokens` trait từ Sanctum — bắt buộc để `createToken()` hoạt động.

**Cách làm:**
```php
final class User extends Authenticatable
{
    use HasApiTokens;

    protected $fillable = ['name', 'email', 'password', 'status', 'email_verified_at'];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password'          => 'hashed',
    ];

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_role');
    }

    public function permissions(): Collection
    {
        return $this->roles->flatMap(fn($role) => $role->permissions)->unique('id');
    }

    public function can(string $ability, mixed $arguments = []): bool
    {
        return $this->permissions()->contains('slug', $ability);
    }

    public function hasRole(string $roleName): bool
    {
        return $this->roles->contains('name', $roleName);
    }
}
```

**Kết quả hoàn thành:**
- [ ] `HasApiTokens` trait cho Sanctum
- [ ] `password` trong `$hidden` — không bao giờ xuất hiện trong response
- [ ] `password` cast `hashed` — tự bcrypt khi set

**Optimize:** `$with = []` không khai báo — không eager load roles mặc định. Load khi cần bằng `->load('roles')`.

---

### Model: Product

**Artisan:** Đã tạo khi `make:model Product -m` (modify file có sẵn)

**Tại sao:** `base_price` cast `decimal:2` trả string — tránh float precision error khi tính toán tiền.

**Cách làm:**
```php
final class Product extends Model
{
    protected $fillable = ['category_id', 'name', 'slug', 'description', 'base_price', 'attributes', 'status'];

    protected $casts = ['attributes' => 'array', 'base_price' => 'decimal:2'];

    public function category(): BelongsTo { return $this->belongsTo(Category::class); }
    public function variants(): HasMany { return $this->hasMany(ProductVariant::class); }
    public function media(): HasMany { return $this->hasMany(ProductMedia::class)->orderBy('sort_order'); }
    public function reviews(): HasMany { return $this->hasMany(Review::class); }

    public function scopeActive(Builder $query): Builder { return $query->where('status', 'active'); }
    public function scopeSearch(Builder $query, string $term): Builder
    {
        return $query->whereRaw("search_vector @@ to_tsquery('simple', ?)",
            [implode(' & ', array_filter(explode(' ', trim($term))))]);
    }
}
```

**Kết quả hoàn thành:**
- [ ] `base_price` cast `decimal:2` — không dùng float
- [ ] `scopeActive` và `scopeSearch` hoạt động
- [ ] Relationships đầy đủ: category, variants, media, reviews

**Optimize:** Không dùng `$with` — eager load tùy context. List endpoint cần thumbnail, detail endpoint cần variants+media.

---

### Seeder: RolePermissionSeeder

**Artisan:** `php artisan make:seeder RolePermissionSeeder`

**Tại sao:** Seed roles + permissions là foundation cho tất cả RBAC check trong app. Chạy trước AdminUserSeeder.

**Cách làm:**
```php
class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'manage_products', 'manage_categories', 'manage_orders',
            'manage_vouchers', 'manage_users', 'moderate_reviews',
            'refund', 'view_audit', 'view_health',
        ];

        foreach ($permissions as $slug) {
            Permission::firstOrCreate(['slug' => $slug], ['description' => $slug]);
        }

        $adminRole = Role::firstOrCreate(['name' => 'admin'], ['display_name' => 'Administrator']);
        $adminRole->permissions()->sync(Permission::pluck('id'));

        $staffRole = Role::firstOrCreate(['name' => 'staff'], ['display_name' => 'Staff']);
        $staffRole->permissions()->sync(
            Permission::whereIn('slug', ['manage_orders', 'moderate_reviews'])->pluck('id')
        );
    }
}
```

**Kết quả hoàn thành:**
- [ ] Roles `admin` và `staff` được tạo
- [ ] `admin` có tất cả permissions
- [ ] `staff` có `manage_orders` và `moderate_reviews`

**Optimize:** `firstOrCreate` thay vì `create` — seeder idempotent, re-run không duplicate.

---

## Acceptance criteria

- [ ] `php artisan migrate:fresh --seed` chạy không lỗi
- [ ] `php artisan migrate:rollback` chạy không lỗi
- [ ] 22 bảng tồn tại trong DB
- [ ] `vector` extension active: `SELECT * FROM pg_extension WHERE extname = 'vector'`
- [ ] Seeder tạo đủ roles + permissions

---

## Phase 2 — Test Environment Setup

> Thêm vào sau khi schema xong. Cần thiết trước khi viết bất kỳ feature test nào.

### Tạo test database

- [ ] **Tạo database `furniture_test`**

```bash
docker compose exec db psql -U furniture -c "CREATE DATABASE furniture_test;"
```

Expected: `CREATE DATABASE`

### Cập nhật phpunit.xml

- [ ] **Switch DB sang PostgreSQL test DB** — thay block `<php>` trong `src/phpunit.xml`:

```xml
<php>
    <env name="APP_ENV" value="testing"/>
    <env name="APP_MAINTENANCE_DRIVER" value="file"/>
    <env name="BCRYPT_ROUNDS" value="4"/>
    <env name="BROADCAST_CONNECTION" value="null"/>
    <env name="CACHE_STORE" value="array"/>
    <env name="DB_CONNECTION" value="pgsql"/>
    <env name="DB_HOST" value="db"/>
    <env name="DB_PORT" value="5432"/>
    <env name="DB_DATABASE" value="furniture_test"/>
    <env name="DB_USERNAME" value="furniture"/>
    <env name="DB_PASSWORD" value="secret"/>
    <env name="MAIL_MAILER" value="array"/>
    <env name="QUEUE_CONNECTION" value="sync"/>
    <env name="SESSION_DRIVER" value="array"/>
</php>
```

### Model Factories

- [ ] **Cập nhật UserFactory** — thêm `customer()` và `admin()` states:

```php
// src/database/factories/UserFactory.php
public function customer(): static
{
    return $this->afterCreating(function (User $user) {
        $role = Role::firstOrCreate(['name' => 'customer'], ['display_name' => 'Customer']);
        $user->roles()->attach($role);
    });
}

public function admin(): static
{
    return $this->afterCreating(function (User $user) {
        $role = Role::firstOrCreate(['name' => 'super_admin'], ['display_name' => 'Super Admin']);
        $user->roles()->attach($role);
    });
}
```

- [ ] **Tạo CategoryFactory** — `src/database/factories/CategoryFactory.php`

```php
public function definition(): array
{
    $name = fake()->unique()->words(2, true);
    return [
        'name'      => $name,
        'slug'      => Str::slug($name) . '-' . fake()->randomNumber(4),
        'parent_id' => null,
    ];
}
```

- [ ] **Tạo ProductFactory** — `src/database/factories/ProductFactory.php`

States: `archived()` — set status = Archived

- [ ] **Tạo ProductVariantFactory** — `src/database/factories/ProductVariantFactory.php`

Fields: product_id, sku unique, name, attributes=[], price rand(100000-10000000), stock_quantity=100, reserved_quantity=0, is_active=true

States: `outOfStock()` — stock_quantity=0, reserved_quantity=0

- [ ] **Tạo AddressFactory** — `src/database/factories/AddressFactory.php`

Fields: user_id, recipient_name, phone (090#######), address_line1, city='Hà Nội', province='Hà Nội', is_default=false

- [ ] **Tạo VoucherFactory** — `src/database/factories/VoucherFactory.php`

Fields: code unique regexify, type=Fixed, value=50000, max_usage_total=100, current_usage=0, max_usage_per_user=1, status='active'

States: `percentage()`, `exhausted()`, `expired()`

- [ ] **Tạo OrderFactory** — `src/database/factories/OrderFactory.php`

Fields: user_id, status=PendingPayment, subtotal=500000, discount_amount=0, total=500000

- [ ] **Tạo ReviewFactory** — `src/database/factories/ReviewFactory.php`

Fields: user_id, product_id, order_id=null, rating rand(1-5), title sentence, body paragraph, status=Pending

- [ ] **Verify test setup**

```bash
docker compose exec app php artisan test --filter=ExampleTest 2>&1
```

Expected: `Tests: 2 passed`

- [ ] **Commit**

```bash
git add src/phpunit.xml src/database/factories/
git commit -m "test: configure pgsql test DB and add model factories"
```
