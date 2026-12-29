<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser, HasAppAuthentication, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasFactory, HasRoles, InteractsWithAppAuthentication, Notifiable, TwoFactorAuthenticatable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'base_currency',
        'minimum_cash_buffer',
        'password',
        'pin',
        'is_onboarded',
        'terms_accepted_at',
        'terms_version',
        'must_reset_password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'pin',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'pin' => 'hashed',
            'is_onboarded' => 'boolean',
            'two_factor_confirmed_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'must_reset_password' => 'boolean',
            'minimum_cash_buffer' => 'decimal:2',
            'suspended_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    /**
     * Only administrators with a platform role may enter the admin panel.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        if ($this->suspended_at !== null) {
            return false;
        }

        return $this->hasAnyRole([
            'super_admin',
            'platform_admin',
            'user_manager',
            'support_agent',
            'finance_manager',
            'ai_operations',
            'auditor',
        ]);
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('super_admin');
    }

    /**
     * Suspension and restoration emit dedicated audit events, so skip the
     * generic update entry when only moderation fields changed.
     */
    public function shouldAuditEvent(string $event): bool
    {
        if ($event !== 'updated') {
            return true;
        }

        $changed = array_keys($this->getChanges());

        return $changed !== [] && array_diff($changed, [
            'suspended_at',
            'suspension_reason',
            'remember_token',
            'last_login_at',
            'updated_at',
        ]) !== [];
    }

    /** @return HasMany<SocialAccount, $this> */
    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    /** @return HasMany<PaydaySchedule, $this> */
    public function paydaySchedules(): HasMany
    {
        return $this->hasMany(PaydaySchedule::class);
    }

    /** @return HasMany<ExchangeRate, $this> */
    public function exchangeRates(): HasMany
    {
        return $this->hasMany(ExchangeRate::class);
    }

    /** @return HasOne<AiSetting, $this> */
    public function aiSetting(): HasOne
    {
        return $this->hasOne(AiSetting::class);
    }

    /** @return HasMany<UserSubscription, $this> */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(UserSubscription::class);
    }

    public function activeSubscription(): ?UserSubscription
    {
        $this->expireEndedTrials();

        return $this->subscriptions()
            ->whereIn('status', UserSubscription::ACCESS_STATUSES)
            ->latest('id')
            ->first();
    }

    public function expireEndedTrials(): void
    {
        $this->subscriptions()
            ->where('status', 'trialing')
            ->whereNotNull('renews_at')
            ->where('renews_at', '<=', now())
            ->update(['status' => 'expired']);
    }
}
