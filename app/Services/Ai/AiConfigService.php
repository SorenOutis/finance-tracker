<?php

namespace App\Services\Ai;

use App\Models\AiMessage;
use App\Models\AiSetting;
use App\Models\User;
use App\Rules\PublicHttpsEndpoint;

/**
 * Resolves server-side AI provider credentials and usage controls.
 * User-provided API keys are stored encrypted and never returned to clients.
 */
class AiConfigService
{
    /**
     * @return array{endpoint:string,key:?string,model:string,timeout:int,max_tokens:int,temperature:float,daily_message_limit:int,is_enabled:bool,source:string}
     */
    public function settingsFor(User $user): array
    {
        $env = config('services.ai');
        $userSetting = AiSetting::where('user_id', $user->id)->first();

        $userEndpoint = $userSetting?->api_endpoint;
        $endpoint = $userEndpoint && PublicHttpsEndpoint::allows($userEndpoint)
            ? $userEndpoint
            : (string) ($env['endpoint'] ?? 'https://api.openai.com/v1');
        $userKey = $userSetting?->api_key;
        $envKey = $env['key'] ?? null;
        $isEnabled = $userSetting ? (bool) $userSetting->is_enabled : true;
        $key = $isEnabled ? ($userKey ?: $envKey) : null;
        $source = 'env';
        if ($userSetting) {
            $source = 'user';
        }
        if (! $key) {
            $source = 'none';
        }

        return [
            'endpoint' => $endpoint,
            'key' => $key,
            'model' => $userSetting?->model ?: (string) ($env['model'] ?? 'gpt-4o-mini'),
            'timeout' => (int) ($userSetting?->timeout ?: ($env['timeout'] ?? 20)),
            'max_tokens' => (int) ($userSetting?->max_tokens ?: ($env['max_tokens'] ?? 900)),
            'temperature' => (float) ($userSetting?->temperature ?? ($env['temperature'] ?? 0.2)),
            'daily_message_limit' => (int) ($userSetting?->daily_message_limit ?: ($env['daily_message_limit'] ?? 100)),
            'is_enabled' => $isEnabled,
            'source' => $source,
        ];
    }

    public function isConfigured(User $user): bool
    {
        $settings = $this->settingsFor($user);

        return $settings['is_enabled'] && filled($settings['key']);
    }

    public function dailyUsage(User $user): int
    {
        return AiMessage::where('role', 'user')
            ->where('created_at', '>=', now()->startOfDay())
            ->whereHas('conversation', fn ($query) => $query->where('user_id', $user->id))
            ->count();
    }

    public function canSendToday(User $user): bool
    {
        $settings = $this->settingsFor($user);

        return $this->dailyUsage($user) < max(1, $settings['daily_message_limit']);
    }

    /**
     * Safe provider status for Inertia props. Never includes the API key.
     *
     * @return array<string, mixed>
     */
    public function status(User $user): array
    {
        $settings = $this->settingsFor($user);
        $endpoint = (string) $settings['endpoint'];
        $host = parse_url($endpoint, PHP_URL_HOST) ?: null;
        $limit = max(1, $settings['daily_message_limit']);
        $used = $this->dailyUsage($user);

        return [
            'configured' => $this->isConfigured($user),
            'source' => $settings['source'],
            'model' => $settings['model'],
            'endpoint_host' => $host,
            'timeout' => $settings['timeout'],
            'max_tokens' => $settings['max_tokens'],
            'temperature' => $settings['temperature'],
            'daily_message_limit' => $limit,
            'daily_used' => $used,
            'daily_remaining' => max(0, $limit - $used),
            'is_enabled' => $settings['is_enabled'],
        ];
    }
}
