<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Local subscription record synced from Stripe webhooks and checkout.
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
        'stripe_customer_id',
        'stripe_subscription_id',
        'stripe_checkout_session_id',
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

    public function isStripe(): bool
    {
        return filled($this->stripe_subscription_id) || filled($this->stripe_checkout_session_id);
    }
}
