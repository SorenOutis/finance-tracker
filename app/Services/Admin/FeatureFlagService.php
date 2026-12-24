<?php

namespace App\Services\Admin;

use App\Models\FeatureFlag;
use Illuminate\Support\Facades\Cache;

/**
 * Backend source of truth for feature availability.
 * Unknown flags are enabled so existing behavior never changes by default.
 */
class FeatureFlagService
{
    public const CACHE_PREFIX = 'feature_flag:';

    public function enabled(string $key): bool
    {
        return (bool) Cache::remember(
            self::CACHE_PREFIX.$key,
            now()->addMinutes(10),
            fn (): bool => FeatureFlag::query()->where('key', $key)->value('enabled') ?? true,
        );
    }

    public function forget(string $key): void
    {
        Cache::forget(self::CACHE_PREFIX.$key);
    }
}
