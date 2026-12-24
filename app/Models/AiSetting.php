<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiSetting extends Model
{
    use Auditable;

    protected $fillable = [
        'user_id',
        'api_endpoint',
        'api_key',
        'model',
        'timeout',
        'max_tokens',
        'temperature',
        'daily_message_limit',
        'is_enabled',
    ];

    protected $hidden = [
        'api_key',
    ];

    protected $casts = [
        'api_key' => 'encrypted',
        'temperature' => 'float',
        'is_enabled' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
