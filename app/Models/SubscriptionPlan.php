<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SubscriptionPlan extends Model
{
    use Auditable;

    protected $fillable = [
        'name',
        'slug',
        'polar_product_id',
        'description',
        'price',
        'trial_text',
        'trial_days',
        'billing_interval',
        'features',
        'usage_limits',
        'is_active',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'trial_days' => 'integer',
        'features' => 'array',
        'usage_limits' => 'array',
        'is_active' => 'boolean',
    ];

    /** @return HasMany<UserSubscription, $this> */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(UserSubscription::class);
    }

    public function isRecurring(): bool
    {
        return in_array((string) $this->billing_interval, ['monthly', 'yearly'], true);
    }

    public function hasTrial(): bool
    {
        return (int) $this->trial_days > 0;
    }
}
