<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Local subscription record synced from Polar webhooks and checkout.
 */
class UserSubscription extends Model
{
    use Auditable;

    public const STATUSES = ['active', 'trialing', 'past_due', 'canceled', 'expired'];

    protected $fillable = [
        'user_id',
        'subscription_plan_id',
        'status',
        'starts_at',
        'renews_at',
        'canceled_at',
        'payment_provider_reference',
        'polar_subscription_id',
        'polar_checkout_id',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'renews_at' => 'datetime',
        'canceled_at' => 'datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<SubscriptionPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    public function isPolar(): bool
    {
        return filled($this->polar_subscription_id) || filled($this->polar_checkout_id);
    }
}
