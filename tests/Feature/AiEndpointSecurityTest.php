<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AiSetting;
use App\Models\User;
use App\Rules\PublicHttpsEndpoint;
use App\Services\Ai\EndpointResolver;
use App\Services\Ai\FinancialCopilotService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class AiEndpointSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-21 09:00:00');
        $this->user = User::factory()->create(['base_currency' => 'PHP']);
        Account::create([
            'user_id' => $this->user->id,
            'name' => 'Cash',
            'type' => 'cash',
            'initial_balance' => 1000,
            'currency' => 'PHP',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @param  array<string, array<int, string>>  $map
     */
    private function bindResolver(array $map): void
    {
        $this->app->instance(EndpointResolver::class, new class($map) extends EndpointResolver
        {
            /**
             * @param  array<string, array<int, string>>  $map
             */
            public function __construct(private readonly array $map) {}

            public function resolve(string $host): array
            {
                return $this->map[strtolower($host)] ?? [];
            }
        });
    }

    private function aiConfig(): void
    {
        config([
            'services.ai.key' => 'test-key',
            'services.ai.endpoint' => 'https://api.openai.com/v1',
            'services.ai.model' => 'test-model',
            'services.ai.daily_message_limit' => 100,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validPayload(): array
    {
        return [
            'answer' => 'Your balance is ₱1,000.00.',
            'explanation' => 'Based on your recorded wallet balance.',
            'figures' => [['label' => 'Balance', 'value' => '₱1,000.00']],
            'actions' => [],
            'risks' => [],
            'assumptions' => [],
            'suggested_questions' => [],
        ];
    }

    public function test_hostnames_resolving_to_non_public_addresses_are_rejected(): void
    {
        $this->bindResolver([
            'private.example.com' => ['10.0.0.5'],
            'v6private.example.com' => ['fd00::1'],
            'mapped.example.com' => ['::ffff:127.0.0.1'],
            'mixed.example.com' => ['93.184.216.34', '192.168.1.10'],
            'public.example.com' => ['93.184.216.34'],
            'ipv6public.example.com' => ['2606:4700:4700::1111'],
            'unresolved.example.com' => [],
        ]);

        $this->assertFalse(PublicHttpsEndpoint::allows('https://private.example.com/v1'));
        $this->assertFalse(PublicHttpsEndpoint::allows('https://v6private.example.com/v1'));
        $this->assertFalse(PublicHttpsEndpoint::allows('https://mapped.example.com/v1'));
        $this->assertFalse(PublicHttpsEndpoint::allows('https://mixed.example.com/v1'));
        $this->assertFalse(PublicHttpsEndpoint::allows('https://unresolved.example.com/v1'));
        $this->assertTrue(PublicHttpsEndpoint::allows('https://public.example.com/v1'));
        $this->assertTrue(PublicHttpsEndpoint::allows('https://ipv6public.example.com/v1'));
    }

    public function test_endpoint_settings_reject_a_public_hostname_that_resolves_privately(): void
    {
        $this->bindResolver([
            'private.example.com' => ['10.0.0.5'],
            'public.example.com' => ['93.184.216.34'],
        ]);

        $this->actingAs($this->user)
            ->patch(route('settings.ai.update'), [
                'api_endpoint' => 'https://private.example.com/v1',
            ])
            ->assertSessionHasErrors('api_endpoint');

        $this->assertDatabaseCount('ai_settings', 0);

        $this->actingAs($this->user)
            ->patch(route('settings.ai.update'), [
                'api_endpoint' => 'https://public.example.com/v1',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('ai_settings', 1);
    }

    public function test_private_and_reserved_ip_literals_are_rejected(): void
    {
        $blocked = [
            'https://127.0.0.1/v1',
            'https://10.0.0.1/v1',
            'https://172.16.0.1/v1',
            'https://192.168.1.1/v1',
            'https://100.64.0.1/v1',
            'https://169.254.169.254/latest',
            'https://0.0.0.0/v1',
            'https://255.255.255.255/v1',
            'https://[::1]/v1',
            'https://[fc00::1]/v1',
            'https://[fe80::1]/v1',
            'https://[::ffff:127.0.0.1]/v1',
            'https://[64:ff9b::7f00:1]/v1',
            'https://2130706433/v1',
            'https://0x7f.0.0.1/v1',
        ];

        foreach ($blocked as $url) {
            $this->assertFalse(PublicHttpsEndpoint::allows($url), 'Expected blocked: '.$url);
        }

        $this->assertTrue(PublicHttpsEndpoint::allows('https://8.8.8.8/v1'));
        $this->assertTrue(PublicHttpsEndpoint::allows('https://[2606:4700:4700::1111]/v1'));
    }

    public function test_request_options_pin_resolved_addresses_and_disable_redirects(): void
    {
        $counter = (object) ['calls' => 0];
        $this->app->instance(EndpointResolver::class, new class($counter) extends EndpointResolver
        {
            public function __construct(private readonly object $counter) {}

            public function resolve(string $host): array
            {
                $this->counter->calls++;

                return ['93.184.216.34', '2606:4700:4700::1111'];
            }
        });

        $options = PublicHttpsEndpoint::requestOptions('https://api.openai.com/v1/chat/completions');

        $this->assertSame(1, $counter->calls);
        $this->assertFalse($options['allow_redirects']);
        $this->assertFalse($options['curl'][CURLOPT_FOLLOWLOCATION]);
        $this->assertSame(
            ['api.openai.com:443:93.184.216.34,[2606:4700:4700::1111]'],
            $options['curl'][CURLOPT_RESOLVE],
        );
    }

    public function test_dns_rebinding_uses_the_first_public_resolution_and_rejects_private_results(): void
    {
        $counter = (object) ['calls' => 0];
        $this->app->instance(EndpointResolver::class, new class($counter) extends EndpointResolver
        {
            public function __construct(private readonly object $counter) {}

            public function resolve(string $host): array
            {
                $this->counter->calls++;

                return $this->counter->calls === 1 ? ['93.184.216.34'] : ['127.0.0.1'];
            }
        });

        $options = PublicHttpsEndpoint::requestOptions('https://api.openai.com/v1/chat/completions');
        $pinned = $options['curl'][CURLOPT_RESOLVE][0];

        $this->assertSame(1, $counter->calls);
        $this->assertStringContainsString('93.184.216.34', $pinned);
        $this->assertStringNotContainsString('127.0.0.1', $pinned);

        $this->expectException(RuntimeException::class);
        PublicHttpsEndpoint::requestOptions('https://api.openai.com/v1/chat/completions');
    }

    public function test_provider_redirect_responses_are_not_followed_and_fall_back(): void
    {
        $this->aiConfig();
        $this->bindResolver(['api.openai.com' => ['93.184.216.34']]);
        Http::fake([
            '*' => Http::response('', 302, ['Location' => 'https://127.0.0.1/latest']),
        ]);

        $result = app(FinancialCopilotService::class)->ask($this->user, 'What is my balance?');

        $this->assertSame('offline', $result['reply']['source']);
        $this->assertSame('provider_error', $result['reply']['fallback_reason']);
        $this->assertStringContainsString('provider is unavailable', $result['reply']['notice']);
        Http::assertSentCount(1);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '127.0.0.1'));
    }

    public function test_copilot_uses_the_resolved_provider_with_fake_http_and_pins_options(): void
    {
        $this->aiConfig();
        $this->bindResolver(['api.openai.com' => ['93.184.216.34']]);
        Http::fake([
            '*' => Http::response([
                'choices' => [[
                    'message' => ['content' => json_encode($this->validPayload())],
                ]],
            ], 200),
        ]);

        $result = app(FinancialCopilotService::class)->ask($this->user, 'What is my balance?');

        $this->assertSame('ai', $result['reply']['source']);
        Http::assertSent(fn ($request) => $request->url() === 'https://api.openai.com/v1/chat/completions');
    }

    public function test_stored_endpoint_that_resolves_privately_is_ignored(): void
    {
        $this->aiConfig();
        $this->bindResolver([
            'private.example.com' => ['10.0.0.5'],
            'api.openai.com' => ['93.184.216.34'],
        ]);
        AiSetting::create([
            'user_id' => $this->user->id,
            'api_endpoint' => 'https://private.example.com/v1',
            'api_key' => 'user-key',
            'is_enabled' => true,
        ]);
        Http::fake([
            '*' => Http::response('Server error', 500),
        ]);

        app(FinancialCopilotService::class)->ask($this->user, 'What is my balance?');

        Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://api.openai.com/v1'));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'private.example.com'));
    }
}
