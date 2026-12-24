<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Announcement extends Model
{
    use Auditable;

    public const TYPES = ['info', 'maintenance', 'warning', 'update'];

    public const STATUSES = ['draft', 'scheduled', 'published', 'expired', 'archived'];

    protected $fillable = [
        'title',
        'message',
        'type',
        'status',
        'audience',
        'starts_at',
        'expires_at',
        'published_at',
        'created_by',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'expires_at' => 'datetime',
        'published_at' => 'datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
