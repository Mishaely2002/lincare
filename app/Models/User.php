<?php

namespace App\Models;

use App\Support\Access;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active && $this->hasAnyRole(Access::STAFF_PANEL_ROLES);
    }

    /** Storefront password reset uses the branded, queued email. */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new \App\Notifications\CustomerResetPassword($token));
    }

    /** Hours an account-activation link stays valid. */
    public static function activationLinkHours(): int
    {
        return max(1, (int) config('auth.verification.expire_hours', 24));
    }

    /** Signed, expiring link that activates this account (no secrets in it, only the id and an email hash). */
    public function activationUrl(): string
    {
        return \Illuminate\Support\Facades\URL::temporarySignedRoute('verification.verify', now()->addHours(self::activationLinkHours()), [
            'id' => $this->getKey(),
            'hash' => sha1($this->getEmailForVerification()),
        ]);
    }

    /** Account activation: sent straight away (not queued) so the customer can activate immediately. */
    public function sendEmailVerificationNotification(): void
    {
        \Illuminate\Support\Facades\Mail::to($this->email)
            ->send(new \App\Mail\AccountActivationMail($this, $this->activationUrl(), self::activationLinkHours()));
    }

    public function isStaff(): bool
    {
        return $this->hasAnyRole(Access::STAFF_PANEL_ROLES);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }

    public function cart(): HasOne
    {
        return $this->hasOne(Cart::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class)->latest();
    }

    public function wishlistItems(): HasMany
    {
        return $this->hasMany(WishlistItem::class);
    }

    public function rider(): HasOne
    {
        return $this->hasOne(Rider::class);
    }

    public function isRider(): bool
    {
        return $this->hasRole(Access::RIDER) && $this->rider()->where('is_active', true)->exists();
    }

    /** Where to send this user after signing in. */
    public function homeUrl(): string
    {
        return match (true) {
            $this->isStaff() => url('/admin'),
            $this->hasRole(Access::RIDER) => route('rider.index'),
            default => route('shop.home'),
        };
    }
}
