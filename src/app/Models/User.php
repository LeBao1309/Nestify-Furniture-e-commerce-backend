<?php
namespace App\Models;
use App\Enums\UserStatus;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Illuminate\Contracts\Auth\MustVerifyEmail as MustVerifyEmailContract;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmailContract
{
    use HasApiTokens, HasFactory, Notifiable, MustVerifyEmailTrait;

    protected $fillable = ['name', 'email', 'password', 'status', 'personalization_enabled', 'email_verified_at'];
    protected $hidden   = ['password', 'remember_token'];
    protected $casts    = ['status' => UserStatus::class, 'personalization_enabled' => 'boolean', 'email_verified_at' => 'datetime', 'password' => 'hashed'];

    public function roles()        { return $this->belongsToMany(Role::class, 'user_role'); }
    public function addresses()    { return $this->hasMany(Address::class); }
    public function cart()         { return $this->hasOne(Cart::class); }
    public function wishlist()     { return $this->hasOne(Wishlist::class); }
    public function orders()       { return $this->hasMany(Order::class); }
    public function reviews()      { return $this->hasMany(Review::class); }
    public function roomScenes()   { return $this->hasMany(RoomScene::class); }
    public function auditLogs()    { return $this->hasMany(AuditLog::class); }

    public function scopeActive($query) { return $query->where('status', UserStatus::Active); }

    /**
     * Whether the user is assigned a role by name (e.g. 'super_admin').
     */
    public function hasRole(string $name): bool
    {
        $this->loadMissing('roles');

        return $this->roles->contains('name', $name);
    }

    /**
     * Whether any of the user's roles grants the given permission slug.
     * Used by the authorization Gate (see AppServiceProvider).
     */
    public function hasPermission(string $slug): bool
    {
        $this->loadMissing('roles.permissions');

        return $this->roles->some(
            fn ($role) => $role->permissions->contains('slug', $slug)
        );
    }

    /**
     * Whether the user is a staff member (any back-office role) rather than a
     * plain shopper. Canonical definition shared with UserService: a customer
     * has no role other than 'customer'. New registrations receive that marker;
     * legacy shoppers may still have no role. Staff — super_admin included — are
     * blocked from purchasing and are the only accounts allowed into the admin area.
     */
    public function isStaff(): bool
    {
        $this->loadMissing('roles');

        return $this->roles->contains(fn ($role) => $role->name !== 'customer');
    }

    /**
     * Send the SPA-aware verification email (link points at the frontend),
     * overriding the trait's default which targets a server-side signed route.
     */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new \App\Notifications\VerifyEmailNotification());
    }

    /**
     * Send the SPA-aware password-reset email (link points at the frontend),
     * overriding the trait's default which targets a server-side `password.reset` route.
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new \App\Notifications\ResetPasswordNotification($token));
    }
}
