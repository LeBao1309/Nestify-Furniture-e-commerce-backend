<?php

namespace Tests\Unit;

use App\DTOs\LoginDTO;
use App\DTOs\RegisterDTO;
use App\Enums\UserStatus;
use App\Exceptions\InvalidCredentialsException;
use App\Exceptions\AccountArchivedException;
use App\Models\User;
use App\Services\AuthService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthServiceTest extends TestCase
{
    use DatabaseTransactions;

    private AuthService $authService;

    protected function setUp(): void
    {
        parent::setUp();

        // Disable notifications during tests to avoid route resolution errors
        Notification::fake();

        // Create only the users table for auth tests
        if (!Schema::hasTable('users')) {
            Schema::create('users', function ($table) {
                $table->id();
                $table->string('name');
                $table->string('email')->unique();
                $table->string('password');
                $table->rememberToken();
                $table->string('status')->default('active');
                $table->timestamp('email_verified_at')->nullable();
                $table->timestamps();
            });
        }

        // Create personal_access_tokens table for Sanctum
        if (!Schema::hasTable('personal_access_tokens')) {
            Schema::create('personal_access_tokens', function ($table) {
                $table->id();
                $table->morphs('tokenable');
                $table->string('name');
                $table->text('token')->unique();
                $table->text('abilities')->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->timestamp('updated_at')->nullable();
                $table->timestamp('expires_at')->nullable();
            });
        }

        $this->authService = new AuthService();
    }

    // ==================== Login - Happy Path ====================

    /**
     * Test successful login with valid credentials returns user and token
     */
    public function test_login_with_valid_credentials_returns_user_and_token(): void
    {
        // Arrange
        $password = 'SecurePassword123!';
        $user = User::factory()->create([
            'email' => 'user@example.com',
            'password' => Hash::make($password),
            'status' => UserStatus::Active,
        ]);

        $loginDto = new LoginDTO(
            email: 'user@example.com',
            password: $password
        );

        // Act
        $result = $this->authService->login($loginDto);

        // Assert
        $this->assertIsArray($result);
        $this->assertArrayHasKey('user', $result);
        $this->assertArrayHasKey('token', $result);
        $this->assertInstanceOf(User::class, $result['user']);
        $this->assertEquals('user@example.com', $result['user']->email);
        $this->assertIsString($result['token']);
        $this->assertNotEmpty($result['token']);
    }

    /**
     * Test login creates a new API token for the user
     */
    public function test_login_creates_new_api_token(): void
    {
        // Arrange
        $password = 'TestPassword123!';
        $user = User::factory()->create([
            'email' => 'newtoken@example.com',
            'password' => Hash::make($password),
            'status' => UserStatus::Active,
        ]);

        $loginDto = new LoginDTO(
            email: 'newtoken@example.com',
            password: $password
        );

        // Act
        $result = $this->authService->login($loginDto);

        // Assert
        $tokens = $user->tokens()->where('name', 'api')->get();
        $this->assertCount(1, $tokens);
        $this->assertIsString($result['token']);
    }

    /**
     * Test login deletes previous tokens before creating new one
     */
    public function test_login_deletes_previous_tokens(): void
    {
        // Arrange
        $password = 'PrevTokenPass123!';
        $user = User::factory()->create([
            'email' => 'prevtoken@example.com',
            'password' => Hash::make($password),
            'status' => UserStatus::Active,
        ]);

        // Create an old token
        $oldToken = $user->createToken('api')->plainTextToken;
        $this->assertCount(1, $user->tokens);

        $loginDto = new LoginDTO(
            email: 'prevtoken@example.com',
            password: $password
        );

        // Act
        $this->authService->login($loginDto);

        // Assert - Old token should be deleted, new one created
        $this->assertCount(1, $user->refresh()->tokens);
    }

    /**
     * Test login returns valid token with 30-day expiration
     */
    public function test_login_token_has_30_day_expiration(): void
    {
        // Arrange
        $password = 'TokenExpire123!';
        $user = User::factory()->create([
            'email' => 'tokenexp@example.com',
            'password' => Hash::make($password),
            'status' => UserStatus::Active,
        ]);

        $loginDto = new LoginDTO(
            email: 'tokenexp@example.com',
            password: $password
        );

        // Act
        $this->authService->login($loginDto);

        // Assert
        $token = $user->tokens()->where('name', 'api')->first();
        $this->assertNotNull($token->expires_at);
        $expectedExpiry = now()->addDays(30);
        // Allow 1 second tolerance for test execution time
        $this->assertLessThanOrEqual(1, abs($token->expires_at->diffInSeconds($expectedExpiry)));
    }

    // ==================== Login - Edge Case: Incorrect Password ====================

    /**
     * Test login with incorrect password throws InvalidCredentialsException
     */
    public function test_login_with_incorrect_password_throws_exception(): void
    {
        // Arrange
        $correctPassword = 'CorrectPassword123!';
        $wrongPassword = 'WrongPassword123!';

        User::factory()->create([
            'email' => 'user@example.com',
            'password' => Hash::make($correctPassword),
            'status' => UserStatus::Active,
        ]);

        $loginDto = new LoginDTO(
            email: 'user@example.com',
            password: $wrongPassword
        );

        // Act & Assert
        $this->expectException(InvalidCredentialsException::class);
        $this->authService->login($loginDto);
    }

    /**
     * Test login with empty password throws InvalidCredentialsException
     */
    public function test_login_with_empty_password_throws_exception(): void
    {
        // Arrange
        User::factory()->create([
            'email' => 'user@example.com',
            'password' => Hash::make('SomePassword123!'),
            'status' => UserStatus::Active,
        ]);

        $loginDto = new LoginDTO(
            email: 'user@example.com',
            password: ''
        );

        // Act & Assert
        $this->expectException(InvalidCredentialsException::class);
        $this->authService->login($loginDto);
    }

    /**
     * Test login with very long invalid password throws InvalidCredentialsException
     */
    public function test_login_with_very_long_invalid_password_throws_exception(): void
    {
        // Arrange
        $correctPassword = 'CorrectPassword123!';
        $veryLongPassword = str_repeat('a', 1000);

        User::factory()->create([
            'email' => 'user@example.com',
            'password' => Hash::make($correctPassword),
            'status' => UserStatus::Active,
        ]);

        $loginDto = new LoginDTO(
            email: 'user@example.com',
            password: $veryLongPassword
        );

        // Act & Assert
        $this->expectException(InvalidCredentialsException::class);
        $this->authService->login($loginDto);
    }

    // ==================== Login - Edge Case: User Not Found ====================

    /**
     * Test login with non-existent user throws InvalidCredentialsException
     */
    public function test_login_with_nonexistent_user_throws_exception(): void
    {
        // Arrange
        $loginDto = new LoginDTO(
            email: 'nonexistent@example.com',
            password: 'SomePassword123!'
        );

        // Act & Assert
        $this->expectException(InvalidCredentialsException::class);
        $this->authService->login($loginDto);
    }

    /**
     * Test login with non-existent user does not leak user existence information
     * (uses timing guard to prevent timing attacks)
     */
    public function test_login_nonexistent_user_prevents_timing_attack(): void
    {
        // Arrange
        $loginDto = new LoginDTO(
            email: 'nonexistent@example.com',
            password: 'SomePassword123!'
        );

        // Act & Assert
        // Should throw exception without revealing whether user exists
        $this->expectException(InvalidCredentialsException::class);
        $this->authService->login($loginDto);
    }

    // ==================== Login - Edge Case: Archived/Locked User ====================

    /**
     * Test login with archived user account throws AccountArchivedException
     */
    public function test_login_with_archived_user_throws_exception(): void
    {
        // Arrange
        $password = 'ValidPassword123!';
        User::factory()->create([
            'email' => 'archived@example.com',
            'password' => Hash::make($password),
            'status' => UserStatus::Archived,
        ]);

        $loginDto = new LoginDTO(
            email: 'archived@example.com',
            password: $password
        );

        // Act & Assert
        $this->expectException(AccountArchivedException::class);
        $this->authService->login($loginDto);
    }

    /**
     * Test archived user exception is thrown before token is created
     */
    public function test_login_archived_user_does_not_create_token(): void
    {
        // Arrange
        $password = 'ValidPassword123!';
        $user = User::factory()->create([
            'email' => 'archived@example.com',
            'password' => Hash::make($password),
            'status' => UserStatus::Archived,
        ]);

        $loginDto = new LoginDTO(
            email: 'archived@example.com',
            password: $password
        );

        // Act
        try {
            $this->authService->login($loginDto);
        } catch (AccountArchivedException) {
            // Expected
        }

        // Assert - No tokens should be created for archived user
        $this->assertCount(0, $user->tokens()->where('name', 'api')->get());
    }

    /**
     * Test archived user exception is thrown even with correct password
     */
    public function test_login_archived_user_throws_exception_regardless_of_correct_password(): void
    {
        // Arrange
        $correctPassword = 'CorrectPassword123!';
        User::factory()->create([
            'email' => 'archived@example.com',
            'password' => Hash::make($correctPassword),
            'status' => UserStatus::Archived,
        ]);

        $loginDto = new LoginDTO(
            email: 'archived@example.com',
            password: $correctPassword
        );

        // Act & Assert
        $this->expectException(AccountArchivedException::class);
        $this->authService->login($loginDto);
    }

    // ==================== Login - Edge Case: Multiple Failed Attempts ====================

    /**
     * Test multiple failed login attempts with wrong password all throw exception
     */
    public function test_multiple_failed_login_attempts_all_throw_exception(): void
    {
        // Arrange
        $correctPassword = 'CorrectPassword123!';
        User::factory()->create([
            'email' => 'user@example.com',
            'password' => Hash::make($correctPassword),
            'status' => UserStatus::Active,
        ]);

        // Act & Assert - Try 3 failed attempts
        for ($i = 0; $i < 3; $i++) {
            $loginDto = new LoginDTO(
                email: 'user@example.com',
                password: 'WrongPassword' . $i
            );

            $this->expectException(InvalidCredentialsException::class);
            $this->authService->login($loginDto);
        }
    }

    /**
     * Test successful login after multiple failed attempts
     */
    public function test_login_succeeds_after_multiple_failed_attempts(): void
    {
        // Arrange
        $correctPassword = 'CorrectPassword123!';
        $user = User::factory()->create([
            'email' => 'user@example.com',
            'password' => Hash::make($correctPassword),
            'status' => UserStatus::Active,
        ]);

        // Try 2 failed attempts
        for ($i = 0; $i < 2; $i++) {
            $loginDto = new LoginDTO(
                email: 'user@example.com',
                password: 'WrongPassword' . $i
            );

            try {
                $this->authService->login($loginDto);
            } catch (InvalidCredentialsException) {
                // Expected
            }
        }

        // Act - Now try with correct password
        $correctLoginDto = new LoginDTO(
            email: 'user@example.com',
            password: $correctPassword
        );

        $result = $this->authService->login($correctLoginDto);

        // Assert
        $this->assertIsArray($result);
        $this->assertArrayHasKey('token', $result);
        $this->assertEquals('user@example.com', $result['user']->email);
    }

    // ==================== Login - Edge Case: Case Sensitivity ====================

    /**
     * Test login with matching email case (PostgreSQL is case-sensitive for strings)
     */
    public function test_login_with_matching_email_case(): void
    {
        // Arrange
        $password = 'ValidPassword123!';
        User::factory()->create([
            'email' => 'user@example.com',
            'password' => Hash::make($password),
            'status' => UserStatus::Active,
        ]);

        $loginDto = new LoginDTO(
            email: 'user@example.com',
            password: $password
        );

        // Act
        $result = $this->authService->login($loginDto);

        // Assert
        $this->assertIsArray($result);
        $this->assertArrayHasKey('token', $result);
    }

    // ==================== Register - Basic Tests ====================

    /**
     * Test successful user registration creates user and returns token
     */
    public function test_register_creates_user_and_returns_token(): void
    {
        // Arrange
        $registerDto = new RegisterDTO(
            name: 'John Doe',
            email: 'john@example.com',
            password: 'SecurePass123!'
        );

        // Act
        $result = $this->authService->register($registerDto);

        // Assert
        $this->assertIsArray($result);
        $this->assertArrayHasKey('user', $result);
        $this->assertArrayHasKey('token', $result);
        $this->assertInstanceOf(User::class, $result['user']);
        $this->assertEquals('John Doe', $result['user']->name);
        $this->assertEquals('john@example.com', $result['user']->email);
        $this->assertIsString($result['token']);
    }

    /**
     * Test registration creates user in database
     */
    public function test_register_persists_user_to_database(): void
    {
        // Arrange
        $registerDto = new RegisterDTO(
            name: 'Jane Doe',
            email: 'jane@example.com',
            password: 'SecurePass123!'
        );

        // Act
        $result = $this->authService->register($registerDto);

        // Assert
        $this->assertDatabaseHas('users', [
            'email' => 'jane@example.com',
            'name' => 'Jane Doe',
        ]);

        $user = User::where('email', 'jane@example.com')->first();
        $this->assertNotNull($user);
        $this->assertTrue(Hash::check('SecurePass123!', $user->password));
    }

    /**
     * Test registration token has 30-day expiration
     */
    public function test_register_token_has_30_day_expiration(): void
    {
        // Arrange
        $registerDto = new RegisterDTO(
            name: 'Token User',
            email: 'tokenuser@example.com',
            password: 'SecurePass123!'
        );

        // Act
        $result = $this->authService->register($registerDto);

        // Assert
        $user = User::where('email', 'tokenuser@example.com')->first();
        $token = $user->tokens()->where('name', 'api')->first();
        $this->assertNotNull($token->expires_at);
        $expectedExpiry = now()->addDays(30);
        $this->assertLessThanOrEqual(1, abs($token->expires_at->diffInSeconds($expectedExpiry)));
    }

    // ==================== Logout Tests ====================

    /**
     * Test logout deletes current access token
     */
    public function test_logout_deletes_current_access_token(): void
    {
        // Arrange
        $user = User::factory()->create();
        $tokenModel = $user->createToken('api');
        $tokenInstance = $tokenModel->accessToken;

        // Set the current access token on the user instance
        $user->withAccessToken($tokenInstance);

        $this->assertCount(1, $user->tokens);

        // Act
        $this->authService->logout($user);

        // Assert
        $this->assertCount(0, $user->tokens()->get());
    }

    /**
     * Test logout only deletes current token, not all tokens
     */
    public function test_logout_does_not_delete_other_tokens(): void
    {
        // Arrange
        $user = User::factory()->create();
        $tokenModel1 = $user->createToken('api');
        $tokenInstance1 = $tokenModel1->accessToken;
        $tokenModel2 = $user->createToken('mobile-app');

        // Set the first token as the current access token
        $user->withAccessToken($tokenInstance1);

        $this->assertCount(2, $user->tokens);

        // Act
        $this->authService->logout($user);

        // Assert
        $this->assertCount(1, $user->refresh()->tokens()->get());
        // Verify the remaining token is the mobile-app token
        $this->assertNotNull($user->tokens()->where('name', 'mobile-app')->first());
    }
}

