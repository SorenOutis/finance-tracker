<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Append-only record of administrative activity.
 * Never store passwords, API keys, tokens or full financial records here.
 */
class AdminActivityLog extends Model
{
    public const SEVERITIES = ['info', 'warning', 'critical'];

    protected $fillable = [
        'admin_id',
        'action',
        'severity',
        'subject_type',
        'subject_id',
        'reason',
        'metadata',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'metadata' => 'array',
    ];

    /** @return BelongsTo<User, $this> */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
