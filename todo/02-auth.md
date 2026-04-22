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
