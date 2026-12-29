<?php

namespace App\Services\Branding;

use App\Services\Admin\PlatformSettingsService;
use Illuminate\Support\Facades\Storage;

class LogoService
{
    public const SETTING_KEY = 'branding.logo_path';

    public const DIRECTORY = 'branding';

    public const DEFAULT_ASSET = 'images/logo.png';

    public function __construct(private readonly PlatformSettingsService $settings) {}

    /**
     * The stored path of the uploaded logo, when the file still exists.
     */
    public function customPath(): ?string
    {
        $path = $this->settings->get(self::SETTING_KEY);

        if (! is_string($path) || $path === '') {
            return null;
        }

        return Storage::disk('public')->exists($path) ? $path : null;
    }

    public function hasCustomLogo(): bool
    {
        return $this->customPath() !== null;
    }

    /**
     * URL of the active logo: the admin upload when present, else the default asset.
     */
    public function url(): string
    {
        $path = $this->customPath();

        return $path !== null
            ? Storage::disk('public')->url($path)
            : asset(self::DEFAULT_ASSET);
    }

    /**
     * Save the uploaded logo path and delete the previous upload.
     */
    public function save(?string $path, ?int $updatedBy = null): void
    {
        $previous = $this->customPath();

        if ($previous !== null && $previous !== $path) {
            Storage::disk('public')->delete($previous);
        }

        $this->settings->set(
            self::SETTING_KEY,
            filled($path) ? $path : null,
            'branding',
            $updatedBy,
        );
    }

    /**
     * Remove the uploaded logo and fall back to the default asset.
     */
    public function remove(?int $updatedBy = null): void
    {
        $previous = $this->customPath();

        if ($previous !== null) {
            Storage::disk('public')->delete($previous);
        }

        $this->settings->set(self::SETTING_KEY, null, 'branding', $updatedBy);
    }
}
