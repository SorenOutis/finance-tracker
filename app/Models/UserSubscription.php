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

    /**
     * Statuses that still grant access. Keep in sync with the access rule.
     */
    public const ACCESS_STATUSES = ['active', 'trialing', 'past_due'];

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

    /**
     * Subscriptions that still grant access right now.
     *
     * A past due subscription keeps access until Polar reports it as refunded
     * or unpaid. Canceled and expired rows never grant access.
     */
    public function isAccessActive(): bool
    {
        if (! in_array($this->status, self::ACCESS_STATUSES, true)) {
            return false;
        }

        if ($this->status === 'trialing' && $this->renews_at !== null && $this->renews_at->isPast()) {
            return false;
        }

        return true;
    }

    public function isTrial(): bool
    {
        return $this->status === 'trialing';
    }
}
