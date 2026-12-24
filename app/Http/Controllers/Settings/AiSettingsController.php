<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\AiSetting;
use App\Rules\PublicHttpsEndpoint;
use App\Services\Ai\AiConfigService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class AiSettingsController extends Controller
{
    public function __construct(private readonly AiConfigService $aiConfig) {}

    public function edit(Request $request)
    {
        $user = $request->user();
        $setting = AiSetting::where('user_id', $user->id)->first();
        $status = $this->aiConfig->status($user);

        return Inertia::render('settings/Ai', [
            'status' => $status,
            'hasUserKey' => filled($setting?->api_key),
            'values' => [
                'api_endpoint' => $setting?->api_endpoint ?? '',
                'model' => $setting?->model ?? '',
                'timeout' => $setting?->timeout,
                'max_tokens' => $setting?->max_tokens,
                'temperature' => $setting?->temperature,
                'daily_message_limit' => $setting?->daily_message_limit,
                'is_enabled' => $setting ? $setting->is_enabled : true,
            ],
        ]);
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'api_endpoint' => ['nullable', 'string', 'max:255', new PublicHttpsEndpoint],
            'api_key' => ['nullable', 'string', 'max:500'],
            'model' => ['nullable', 'string', 'max:100'],
            'timeout' => ['nullable', 'integer', 'min:1', 'max:120'],
            'max_tokens' => ['nullable', 'integer', 'min:64', 'max:4000'],
            'temperature' => ['nullable', 'numeric', 'min:0', 'max:2'],
            'daily_message_limit' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'is_enabled' => ['nullable', 'boolean'],
        ]);

        $userId = $request->user()->id;
        $setting = AiSetting::firstOrNew(['user_id' => $userId]);

        $setting->api_endpoint = $validated['api_endpoint'] ?? null;
        $setting->model = $validated['model'] ?? null;
        $setting->timeout = $validated['timeout'] ?? null;
        $setting->max_tokens = $validated['max_tokens'] ?? null;
        $setting->temperature = $validated['temperature'] ?? null;
        $setting->daily_message_limit = $validated['daily_message_limit'] ?? null;
        $setting->is_enabled = (bool) ($validated['is_enabled'] ?? false);

        if ($request->filled('api_key')) {
            $setting->api_key = $validated['api_key'];
        }

        $setting->save();

        return back();
    }

    public function destroyKey(Request $request)
    {
        $setting = AiSetting::where('user_id', $request->user()->id)->first();
        if ($setting) {
            $setting->api_key = null;
            $setting->save();
        }

        return back();
    }
}
