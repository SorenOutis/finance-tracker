<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Services\Admin\FeatureFlagService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class FeatureFlag extends Model
{
    use Auditable;

    protected $fillable = [
        'key',
        'name',
        'description',
        'enabled',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'enabled' => 'boolean',
    ];

    protected static function booted(): void
    {
        $forget = fn (FeatureFlag $flag) => Cache::forget(FeatureFlagService::CACHE_PREFIX.$flag->key);

        static::saved($forget);
        static::deleted($forget);
    }
}
