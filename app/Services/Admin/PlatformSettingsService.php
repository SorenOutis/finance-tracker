<?php

namespace App\Services\Admin;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Cache;

class PlatformSettingsService
{
    public const CACHE_PREFIX = 'platform_setting:';

    public function get(string $key, ?string $default = null): ?string
    {
        return Cache::remember(
            self::CACHE_PREFIX.$key,
            now()->addMinutes(10),
            fn (): ?string => PlatformSetting::query()->where('key', $key)->value('value') ?? $default,
        );
    }

    public function set(string $key, ?string $value, string $group = 'general', ?int $updatedBy = null): PlatformSetting
    {
        $setting = PlatformSetting::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value, 'group' => $group, 'updated_by' => $updatedBy],
        );
        Cache::forget(self::CACHE_PREFIX.$key);

        return $setting;
    }
}
