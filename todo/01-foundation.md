# 01 — Foundation: Migrations + Models + RBAC

> **Phụ thuộc:** Không có — đây là task đầu tiên.
> **Complexity:** L — nhiều file nhưng không có business logic phức tạp.
> **Unblocks:** Tất cả các domain khác.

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

---

### Migration: products table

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

---

### Migration: product_variants table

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

---

### Migration: orders table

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

---

### Migration: order_items table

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

---

### Migration: payments table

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

---

### Migration: embeddings table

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

---

### Model: User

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

---

### Model: Product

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

---

### Seeder: RolePermissionSeeder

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

---

## Acceptance criteria

- [ ] `php artisan migrate:fresh --seed` chạy không lỗi
- [ ] `php artisan migrate:rollback` chạy không lỗi
- [ ] 22 bảng tồn tại trong DB
- [ ] `vector` extension active: `SELECT * FROM pg_extension WHERE extname = 'vector'`
- [ ] Seeder tạo đủ roles + permissions
