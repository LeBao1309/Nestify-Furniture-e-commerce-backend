# 02 — Auth & RBAC

> **Phụ thuộc:** `01-foundation` phải xong (users, roles, permissions tables).
> **Complexity:** M
> **Endpoints:** POST /register, POST /login, POST /logout, GET /me, POST /forgot-password, POST /reset-password, POST /verify-email

---

## Artisan setup commands

```bash
php artisan make:request Auth/RegisterRequest
php artisan make:request Auth/LoginRequest
php artisan make:request Auth/ForgotPasswordRequest
php artisan make:request Auth/ResetPasswordRequest
php artisan make:resource UserResource
php artisan make:middleware ForceJsonResponse
php artisan make:middleware CheckPermission
php artisan make:middleware EnsureEmailVerified
touch app/Services/AuthService.php
touch app/DTOs/RegisterDTO.php
touch app/DTOs/LoginDTO.php
touch app/Exceptions/InvalidCredentialsException.php
touch app/Exceptions/EmailNotVerifiedException.php
```

---

## Response contract

```json
// POST /api/auth/login → 200
{
  "data": {
    "token": "1|abcdef...",
    "user": { "id": 1, "name": "Nguyen A", "email": "a@test.com", "status": "active" }
  }
}

// GET /api/auth/me → 200
{
  "data": {
    "id": 1, "name": "Nguyen A", "email": "a@test.com",
    "status": "active", "email_verified_at": "2026-04-22T00:00:00+00:00",
    "roles": ["admin"]
  }
}

// POST /api/auth/register → 201
{ "data": { "id": 1, "name": "...", "email": "...", "status": "active" } }

// Errors
{ "error": { "code": "UNAUTHENTICATED", "message": "Vui lòng đăng nhập." } }       // 401
{ "error": { "code": "VALIDATION_FAILED", "message": "...", "details": {...} } }   // 422
```

---

## Layer checklist

### Middleware: ForceJsonResponse

**Artisan:** tạo thủ công `app/Http/Middleware/ForceJsonResponse.php`

**Tại sao:** Mọi request đến API phải nhận JSON response — kể cả lỗi 404 do route không tồn tại. Không có middleware này, Laravel mặc định trả HTML cho một số lỗi.

**Cách làm:**
```php
class ForceJsonResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');
        return $next($request);
    }
}
```
Đăng ký trong `bootstrap/app.php`:
```php
->withMiddleware(function (Middleware $middleware) {
    $middleware->prepend(ForceJsonResponse::class);
})
```

**Kết quả hoàn thành:**
- [ ] Request không có `Accept: application/json` vẫn nhận JSON response
- [ ] 404 route not found trả JSON `{ "error": { "code": "NOT_FOUND" } }`

**Optimize:** `prepend` để chạy trước tất cả middleware khác.

---

### Middleware: CheckPermission

**Artisan:** `php artisan make:middleware CheckPermission`

**Tại sao:** Gate thô cho admin endpoints — check user có permission slug không. Policy (fine-grained) xử lý ownership ở Controller.

**Cách làm:**
```php
class CheckPermission
{
    public function handle(Request $request, Closure $next, string $permission = ''): Response
    {
        if (!$request->user()?->can($permission)) {
            return response()->json([
                'error' => ['code' => 'FORBIDDEN', 'message' => 'Bạn không có quyền thực hiện thao tác này.'],
            ], 403);
        }
        return $next($request);
    }
}
```

**Kết quả hoàn thành:**
- [ ] Route không có user (unauthenticated) → 403 (Sanctum đã chặn 401 trước đó)
- [ ] User không có permission → 403 với error code `FORBIDDEN`

**Optimize:** `$request->user()?->can()` dùng `?->` — nếu không có user (unauthenticated), không throw null error, trả về false.

---

### Service: AuthService

**Artisan:** Tạo thủ công: `touch app/Services/AuthService.php`

**Tại sao:** Logic login/register không thuộc Controller. AuthService orchestrate User model + Sanctum token + email notification.

**Cách làm:**
```php
class AuthService
{
    public function register(RegisterDTO $dto): array
    {
        $user = User::create([
            'name'     => $dto->name,
            'email'    => $dto->email,
            'password' => $dto->password, // cast 'hashed' tự bcrypt
        ]);

        $user->sendEmailVerificationNotification();
        $token = $user->createToken('api', [], now()->addDays(30))->plainTextToken;

        return compact('user', 'token');
    }

    public function login(LoginDTO $dto): array
    {
        $user = User::where('email', $dto->email)->first();

        if (!$user || !Hash::check($dto->password, $user->password)) {
            throw new InvalidCredentialsException();
        }

        if ($user->status === 'archived') {
            throw new AccountArchivedException();
        }

        // Revoke token cũ (optional — 1 user 1 token active)
        $user->tokens()->where('name', 'api')->delete();
        $token = $user->createToken('api', [], now()->addDays(30))->plainTextToken;

        return compact('user', 'token');
    }

    public function logout(User $user): void
    {
        $user->currentAccessToken()->delete();
    }
}
```

**Kết quả hoàn thành:**
- [ ] Token có TTL 30 ngày
- [ ] Login xóa token cũ trước khi tạo token mới
- [ ] Không expose logic auth trong Controller

**Optimize:** `$user->tokens()->delete()` xóa tất cả token — dùng khi implement "logout all devices". Hiện tại chỉ xóa token `api`.

---

### Controller: AuthController

**Artisan:** `php artisan make:controller AuthController`

**Tại sao:** Controller là entry point HTTP — nhận FormRequest đã validated, delegate AuthService, return UserResource. Không có business logic.

**Cách làm:**
```php
class AuthController extends Controller
{
    public function register(RegisterRequest $request, AuthService $service): JsonResponse
    {
        try {
            ['user' => $user, 'token' => $token] = $service->register(RegisterDTO::fromRequest($request));
            return response()->json([
                'data' => ['token' => $token, 'user' => new UserResource($user)],
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'error' => ['code' => 'VALIDATION_FAILED', 'message' => $e->getMessage()],
            ], 422);
        }
    }

    public function login(LoginRequest $request, AuthService $service): JsonResponse
    {
        try {
            ['user' => $user, 'token' => $token] = $service->login(LoginDTO::fromRequest($request));
            return response()->json([
                'data' => ['token' => $token, 'user' => new UserResource($user)],
            ]);
        } catch (InvalidCredentialsException) {
            return response()->json([
                'error' => ['code' => 'UNAUTHENTICATED', 'message' => 'Email hoặc mật khẩu không đúng.'],
            ], 401);
        }
    }

    public function logout(Request $request, AuthService $service): JsonResponse
    {
        $service->logout($request->user());
        return response()->json(null, 204);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user()->load('roles'));
    }
}
```

**Kết quả hoàn thành:**
- [ ] `register` → 201
- [ ] `login` invalid credentials → 401 với code `UNAUTHENTICATED`
- [ ] `logout` → 204 no content
- [ ] `me` load roles

**Optimize:** Method injection cho Service — không inject qua constructor vì controller có nhiều method ít liên quan.

---

### Feature Tests

**Artisan:** `php artisan make:test AuthTest`

**Tại sao:** Feature tests verify toàn bộ HTTP stack — middleware, validation, response shape. Unit test không đủ cho auth flow.

**Cách làm:**
```php
class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'Test User', 'email' => 'test@example.com',
            'password' => 'Password123!', 'password_confirmation' => 'Password123!',
        ])
        ->assertCreated()
        ->assertJsonStructure(['data' => ['token', 'user' => ['id', 'name', 'email']]]);
    }

    public function test_login_with_wrong_password_returns_401(): void
    {
        User::factory()->create(['email' => 'a@test.com']);

        $this->postJson('/api/auth/login', ['email' => 'a@test.com', 'password' => 'wrong'])
            ->assertUnauthorized()
            ->assertJsonStructure(['error' => ['code', 'message']]);
    }

    public function test_me_requires_auth(): void
    {
        $this->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_me_returns_user_with_roles(): void
    {
        $user = User::factory()->withRole('admin')->create();

        $this->actingAs($user)->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonStructure(['data' => ['id', 'name', 'email', 'roles']]);
    }
}
```

**Kết quả hoàn thành:**
- [ ] Tất cả test cases xanh
- [ ] `RefreshDatabase` trait để isolate tests

**Optimize:** `actingAs($user)` thay vì tạo token thủ công — nhanh hơn và không cần DB insert token.

---

## Acceptance criteria

- [ ] Register → 201 + token trong response
- [ ] Login đúng → 200 + token
- [ ] Login sai → 401 `UNAUTHENTICATED`
- [ ] `GET /me` không có token → 401
- [ ] `GET /me` có token → 200 với roles
- [ ] Logout → 204, token bị revoke (gọi lại /me → 401)
- [ ] Feature tests xanh

---

## Phase 2 — Implementation Tasks (file-by-file)

> Tất cả file bên dưới đã tồn tại dưới dạng **stub trống** trong `src/`. Chỉ mở và thay nội dung — không tạo mới.

### Bước 1 — FormRequests: điền validation rules

**File `src/app/Http/Requests/Auth/LoginRequest.php`** — tìm `rules() => []`, thay thành:

```php
public function rules(): array
{
    return [
        'email'    => ['required', 'email'],
        'password' => ['required', 'string'],
    ];
}
```

- [ ] `LoginRequest.php` — thêm rules ✏️

---

**File `src/app/Http/Requests/Auth/ForgotPasswordRequest.php`** — thay `rules()`:

```php
public function rules(): array
{
    return ['email' => ['required', 'email']];
}
```

- [ ] `ForgotPasswordRequest.php` — thêm rules ✏️

---

**File `src/app/Http/Requests/Auth/ResetPasswordRequest.php`** — thay `rules()`:

```php
public function rules(): array
{
    return [
        'token'    => ['required', 'string'],
        'email'    => ['required', 'email'],
        'password' => ['required', 'string', 'min:10', 'confirmed'],
    ];
}
```

- [ ] `ResetPasswordRequest.php` — thêm rules ✏️
- [ ] `RegisterRequest.php` — **bỏ qua**, đã có đầy đủ ✅

---

### Bước 2 — UserResource: implement toArray

**File `src/app/Http/Resources/UserResource.php`** — stub hiện tại chỉ trả `['id' => $this->id]`. Thay toàn bộ `toArray`:

```php
public function toArray(Request $request): array
{
    return [
        'id'                => $this->id,
        'name'              => $this->name,
        'email'             => $this->email,
        'email_verified_at' => $this->email_verified_at?->toIso8601String(),
        'status'            => $this->status,
        'roles'             => $this->whenLoaded('roles', fn() => $this->roles->pluck('name')),
        'created_at'        => $this->created_at?->toIso8601String(),
    ];
}
```

> `whenLoaded('roles', ...)` — chỉ xuất roles nếu relationship đã được `->load('roles')` trước đó. Tránh N+1.

- [ ] `UserResource.php` — implement toArray ✏️

---

### Bước 3 — User Model: thêm MustVerifyEmail + relationships

**File `src/app/Models/User.php`** — thêm `implements MustVerifyEmail` và các relationships:

```php
<?php
namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'status'];
    protected $hidden   = ['password', 'remember_token'];
    protected $casts    = [
        'email_verified_at' => 'datetime',
        'password'          => 'hashed',
        'status'            => \App\Enums\UserStatus::class,
    ];

    // Relationships
    public function roles()      { return $this->belongsToMany(Role::class, 'user_role'); }
    public function addresses()  { return $this->hasMany(Address::class); }
    public function cart()       { return $this->hasOne(Cart::class); }
    public function wishlist()   { return $this->hasOne(Wishlist::class); }
    public function orders()     { return $this->hasMany(Order::class); }
    public function reviews()    { return $this->hasMany(Review::class); }
    public function auditLogs()  { return $this->hasMany(AuditLog::class); }

    public function hasRole(string $role): bool
    {
        return $this->roles->contains('name', $role);
    }
}
```

- [ ] `User.php` — thêm `implements MustVerifyEmail`, relationships ✏️

---

### Bước 4 — RegisterController

**File `src/app/Http/Controllers/Auth/RegisterController.php`** — thay toàn bộ:

```php
<?php
namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class RegisterController extends Controller
{
    public function store(RegisterRequest $request): JsonResponse
    {
        $user = User::create([
            'name'     => $request->name,
            'email'    => $request->email,
            'password' => $request->password,
        ]);

        // Gán role customer (seeder đã tạo role này)
        $role = Role::where('name', 'customer')->first();
        if ($role) $user->roles()->attach($role);

        // Gửi email xác thực
        $user->sendEmailVerificationNotification();

        return response()->json([
            'data'  => new UserResource($user),
            'token' => $user->createToken('auth')->plainTextToken,
        ], 201);
    }
}
```

- [ ] `RegisterController.php` — implement store() ✏️

---

### Bước 5 — LoginController

**File `src/app/Http/Controllers/Auth/LoginController.php`** — thay toàn bộ:

```php
<?php
namespace App\Http\Controllers\Auth;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class LoginController extends Controller
{
    public function store(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->email)->first();

        // Kiểm tra credentials
        if (! $user || ! Hash::check($request->password, $user->password)) {
            return response()->json([
                'error' => ['code' => 'INVALID_CREDENTIALS', 'message' => 'Email hoặc mật khẩu không đúng.'],
            ], 401);
        }

        // Kiểm tra tài khoản bị khóa
        if ($user->status === UserStatus::Archived) {
            return response()->json([
                'error' => ['code' => 'ACCOUNT_INACTIVE', 'message' => 'Tài khoản đã bị vô hiệu hóa.'],
            ], 403);
        }

        return response()->json([
            'data'  => new UserResource($user->load('roles')),
            'token' => $user->createToken('auth')->plainTextToken,
        ]);
    }

    // GET /api/auth/me — trả thông tin user hiện tại
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'data' => new UserResource($request->user()->load('roles')),
        ]);
    }
}
```

- [ ] `LoginController.php` — implement store() + me() ✏️

---

### Bước 6 — LogoutController

**File `src/app/Http/Controllers/Auth/LogoutController.php`** — thay toàn bộ:

```php
<?php
namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LogoutController extends Controller
{
    public function destroy(Request $request): JsonResponse
    {
        // Xóa token hiện tại — các token khác (trên thiết bị khác) vẫn còn
        $request->user()->currentAccessToken()->delete();
        return response()->json(null, 204);
    }
}
```

- [ ] `LogoutController.php` — implement destroy() ✏️

---

### Bước 7 — PasswordResetController

**File `src/app/Http/Controllers/Auth/PasswordResetController.php`** — thay toàn bộ:

```php
<?php
namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Password;

class PasswordResetController extends Controller
{
    // POST /api/auth/forgot-password — gửi email link
    public function sendLink(ForgotPasswordRequest $request): JsonResponse
    {
        $status = Password::sendResetLink(['email' => $request->email]);

        return $status === Password::RESET_LINK_SENT
            ? response()->json(['message' => 'Link đặt lại mật khẩu đã được gửi qua email.'])
            : response()->json(['error' => ['code' => 'RESET_FAILED', 'message' => __($status)]], 422);
    }

    // POST /api/auth/reset-password — đặt lại mật khẩu với token
    public function reset(ResetPasswordRequest $request): JsonResponse
    {
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, $password) {
                $user->forceFill(['password' => $password])->save();
                $user->tokens()->delete(); // Thu hồi tất cả tokens cũ sau reset
            }
        );

        return $status === Password::PASSWORD_RESET
            ? response()->json(['message' => 'Mật khẩu đã được đặt lại thành công.'])
            : response()->json(['error' => ['code' => 'RESET_FAILED', 'message' => __($status)]], 422);
    }
}
```

- [ ] `PasswordResetController.php` — implement sendLink() + reset() ✏️

---

### Bước 8 — EmailVerificationController

**File `src/app/Http/Controllers/Auth/EmailVerificationController.php`** — thay toàn bộ:

```php
<?php
namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmailVerificationController extends Controller
{
    // GET /api/auth/verify-email/{id}/{hash}
    public function verify(Request $request): JsonResponse
    {
        $user = User::findOrFail($request->route('id'));

        // Kiểm tra hash hợp lệ — ngăn giả mạo link
        if (! hash_equals(sha1($user->email), (string) $request->route('hash'))) {
            return response()->json([
                'error' => ['code' => 'INVALID_LINK', 'message' => 'Link xác thực không hợp lệ.'],
            ], 403);
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            event(new Verified($user)); // Kích hoạt event — có thể dùng để gửi welcome email
        }

        return response()->json(['message' => 'Email xác thực thành công.']);
    }
}
```

- [ ] `EmailVerificationController.php` — implement verify() ✏️

---

### Bước 9 — Feature Tests (tạo mới)

**Tạo file `src/tests/Feature/Auth/RegisterTest.php`:**

```php
<?php
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// Tạo role customer trước mỗi test (RegisterController cần)
beforeEach(fn() => Role::firstOrCreate(['name' => 'customer'], ['display_name' => 'Customer']));

it('registers a new user and returns 201 with token', function () {
    $this->postJson('/api/auth/register', [
        'name'                  => 'Nguyen Van A',
        'email'                 => 'a@test.com',
        'password'              => 'secret1234',
        'password_confirmation' => 'secret1234',
    ])->assertCreated()
      ->assertJsonStructure(['data' => ['id', 'name', 'email'], 'token']);
});

it('fails with duplicate email — returns 422', function () {
    User::factory()->create(['email' => 'a@test.com']);

    $this->postJson('/api/auth/register', [
        'name'                  => 'Khac',
        'email'                 => 'a@test.com',
        'password'              => 'secret1234',
        'password_confirmation' => 'secret1234',
    ])->assertUnprocessable();
});

it('fails with password shorter than 10 chars — returns 422', function () {
    $this->postJson('/api/auth/register', [
        'name'                  => 'Short',
        'email'                 => 'b@test.com',
        'password'              => 'abc',
        'password_confirmation' => 'abc',
    ])->assertUnprocessable();
});
```

- [ ] `src/tests/Feature/Auth/RegisterTest.php` — tạo mới ✏️

---

**Tạo file `src/tests/Feature/Auth/LoginTest.php`:**

```php
<?php
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('logs in with correct credentials and returns token', function () {
    $user = User::factory()->create(['password' => bcrypt('secret1234')]);

    $this->postJson('/api/auth/login', [
        'email'    => $user->email,
        'password' => 'secret1234',
    ])->assertOk()->assertJsonStructure(['data', 'token']);
});

it('returns 401 with wrong password', function () {
    $user = User::factory()->create();

    $this->postJson('/api/auth/login', [
        'email'    => $user->email,
        'password' => 'wrongpassword',
    ])->assertStatus(401);
});

it('returns 403 for archived user', function () {
    $user = User::factory()->create([
        'status'   => UserStatus::Archived,
        'password' => bcrypt('secret1234'),
    ]);

    $this->postJson('/api/auth/login', [
        'email'    => $user->email,
        'password' => 'secret1234',
    ])->assertStatus(403);
});

it('returns current user info on GET /me', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
         ->getJson('/api/auth/me')
         ->assertOk()
         ->assertJsonPath('data.email', $user->email);
});
```

- [ ] `src/tests/Feature/Auth/LoginTest.php` — tạo mới ✏️

---

### Bước 10 — Chạy test và commit

```bash
# Chạy tất cả auth tests
docker compose exec app php artisan test tests/Feature/Auth/ 2>&1
```

Expected: `Tests: 7 passed`

Nếu có test fail — đọc error message, kiểm tra lại bước tương ứng ở trên.

```bash
git add src/app/Http/Requests/Auth/ \
        src/app/Http/Resources/UserResource.php \
        src/app/Models/User.php \
        src/app/Http/Controllers/Auth/ \
        src/tests/Feature/Auth/
git commit -m "feat: implement auth register, login, me, logout, password reset, email verification"
```

- [ ] `Tests: 7 passed` ✅
- [ ] Commit done ✅


