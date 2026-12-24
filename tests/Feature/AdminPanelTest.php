<?php

namespace Tests\Feature;

use App\Filament\Resources\AdminActivityLogs\AdminActivityLogResource;
use App\Filament\Resources\AiSettings\AiSettingResource;
use App\Filament\Resources\FeatureFlags\FeatureFlagResource;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\UserResource;
use App\Models\AdminActivityLog;
use App\Models\AiMessage;
use App\Models\AiSetting;
use App\Models\Expense;
use App\Models\FeatureFlag;
use App\Models\User;
use App\Services\Admin\AdminDashboardService;
use App\Services\Admin\AuditLogger;
use App\Services\Admin\FeatureFlagService;
use Database\Seeders\AdminRolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-24 10:00:00');
        $this->seed(AdminRolesAndPermissionsSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(string $role = 'super_admin'): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->assignRole($role);

        return $user;
    }

    private function customer(): User
    {
        return User::factory()->create([
            'email_verified_at' => now(),
            'is_onboarded' => true,
        ]);
    }

    // ─── Panel access ───────────────────────────────────────────

    public function test_guests_are_redirected_to_the_admin_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/login')->assertOk();
    }

    public function test_customers_without_an_admin_role_are_forbidden(): void
    {
        $this->actingAs($this->customer())
            ->get('/admin')
            ->assertForbidden();
    }

    public function test_suspended_admins_lose_panel_access(): void
    {
        $admin = $this->admin();
        $admin->forceFill(['suspended_at' => now()])->save();

        $this->actingAs($admin)->get('/admin')->assertForbidden();
    }

    public function test_an_active_admin_can_open_the_dashboard(): void
    {
        $this->actingAs($this->admin())->get('/admin')->assertOk();
    }

    public function test_suspended_customers_are_signed_out_of_the_app(): void
    {
        $customer = $this->customer();
        $customer->forceFill(['suspended_at' => now()])->save();

        $this->actingAs($customer)
            ->get('/dashboard')
            ->assertRedirect('/login');

        $this->assertGuest();
    }

    // ─── RBAC ──────────────────────────────────────────────────

    public function test_resource_visibility_follows_permissions(): void
    {
        $this->actingAs($this->admin('super_admin'));
        $this->assertTrue(UserResource::canViewAny());
        $this->assertTrue(FeatureFlagResource::canViewAny());

        $this->actingAs($this->admin('auditor'));
        $this->assertFalse(UserResource::canViewAny());
        $this->assertTrue(AdminActivityLogResource::canViewAny());
        $this->assertFalse(FeatureFlagResource::canViewAny());
        $this->assertFalse(AiSettingResource::canViewAny());

        $this->actingAs($this->admin('user_manager'));
        $this->assertTrue(UserResource::canViewAny());
        $this->assertFalse(FeatureFlagResource::canViewAny());

        $this->actingAs($this->admin('ai_operations'));
        $this->assertTrue(AiSettingResource::canViewAny());
        $this->assertFalse(UserResource::canViewAny());
    }

    public function test_auditors_cannot_edit_or_delete_audit_records(): void
    {
        $record = AdminActivityLog::create(['action' => 'test.event']);

        $this->assertFalse(AdminActivityLogResource::canEdit($record));
        $this->assertFalse(AdminActivityLogResource::canDelete($record));
    }

    public function test_direct_url_access_is_blocked_for_unauthorized_admins(): void
    {
        $this->actingAs($this->admin('auditor'));

        $this->get('/admin/users')->assertForbidden();
        $this->get('/admin/feature-flags')->assertForbidden();
    }

    public function test_only_super_admins_can_manage_roles(): void
    {
        $target = $this->customer();

        $this->actingAs($this->admin('platform_admin'));
        $this->assertTrue(UserResource::canViewAny());
        $this->assertFalse(auth()->user()->can('manageRoles', $target));

        $this->actingAs($this->admin('super_admin'));
        $this->assertTrue(auth()->user()->can('manageRoles', $target));
    }

    public function test_the_last_super_admin_cannot_be_suspended_or_deleted(): void
    {
        $last = $this->admin();
        $other = $this->admin('platform_admin');

        $this->actingAs($other);
        $this->assertFalse($other->can('suspend', $last));
        $this->assertFalse($other->can('delete', $last));

        $second = $this->admin();
        $this->actingAs($second);
        $this->assertTrue($second->can('delete', $last));
    }

    // ─── AI secrets ───────────────────────────────────────────

    public function test_saved_ai_keys_are_never_rendered_in_the_admin_form(): void
    {
        $target = $this->customer();
        $setting = AiSetting::create([
            'user_id' => $target->id,
            'api_endpoint' => 'https://api.openai.com/v1',
            'api_key' => 'sk-very-secret-key',
            'model' => 'gpt-4o-mini',
        ]);

        $this->actingAs($this->admin())
            ->get("/admin/ai-settings/{$setting->id}/edit")
            ->assertOk()
            ->assertDontSee('sk-very-secret-key');
    }

    public function test_ai_secrets_are_encrypted_at_rest(): void
    {
        $target = $this->customer();
        AiSetting::create([
            'user_id' => $target->id,
            'api_key' => 'sk-very-secret-key',
        ]);

        $raw = \DB::table('ai_settings')->where('user_id', $target->id)->value('api_key');
        $this->assertNotSame('sk-very-secret-key', $raw);
    }

    // ─── Financial privacy in the admin UI ────────────────────

    public function test_user_admin_pages_do_not_expose_financial_records(): void
    {
        $target = $this->customer();
        Expense::create([
            'user_id' => $target->id,
            'amount' => 1234.56,
            'date' => '2026-12-01',
            'category' => 'Private',
            'description' => 'SECRET-EXPENSE-DESCRIPTION',
        ]);

        $this->actingAs($this->admin())
            ->get("/admin/users/{$target->id}")
            ->assertOk()
            ->assertDontSee('SECRET-EXPENSE-DESCRIPTION');
    }

    // ─── Audit logging ────────────────────────────────────────

    public function test_admin_changes_are_audited_and_customer_changes_are_not(): void
    {
        $flag = FeatureFlag::create(['key' => 'test_flag', 'name' => 'Test', 'enabled' => true]);

        $this->actingAs($this->admin());
        $flag->update(['enabled' => false]);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'feature_flag.updated']);

        AdminActivityLog::query()->delete();
        $this->actingAs($this->customer());
        $flag->update(['enabled' => true]);
        $this->assertDatabaseCount('admin_activity_logs', 0);
    }

    public function test_audit_metadata_redacts_secrets(): void
    {
        $this->actingAs($this->admin());
        AuditLogger::log('security.test', null, [
            'api_key' => 'sk-super-secret',
            'nested' => ['password' => 'hunter2'],
            'safe' => 'visible',
        ]);

        $log = AdminActivityLog::first();
        $metadata = json_encode($log->metadata);

        $this->assertStringNotContainsString('sk-super-secret', $metadata);
        $this->assertStringNotContainsString('hunter2', $metadata);
        $this->assertStringContainsString('visible', $metadata);
        $this->assertSame('[redacted]', $log->metadata['api_key']);
    }

    public function test_user_manager_can_suspend_through_the_admin_table_action(): void
    {
        $manager = $this->admin('user_manager');
        $target = $this->customer();
        $this->actingAs($manager);

        Livewire::test(ListUsers::class)
            ->callAction(
                TestAction::make('suspend')->table($target),
                ['reason' => 'Chargeback fraud'],
            );

        $target->refresh();
        $this->assertTrue($target->isSuspended());
        $this->assertSame('Chargeback fraud', $target->suspension_reason);
        $this->assertDatabaseHas('admin_activity_logs', [
            'action' => 'user.suspended',
            'subject_id' => $target->id,
        ]);
    }

    public function test_unauthorized_access_does_not_mutate_records(): void
    {
        $flag = FeatureFlag::create(['key' => 'test_flag', 'name' => 'Test', 'enabled' => true]);

        $this->actingAs($this->admin('auditor'))
            ->get("/admin/feature-flags/{$flag->id}/edit")
            ->assertForbidden();

        $this->assertTrue($flag->fresh()->enabled);
    }

    // ─── Feature flags ────────────────────────────────────────

    public function test_feature_flags_are_enforced_by_the_backend(): void
    {
        $customer = $this->customer();

        // No flag row → existing behavior (enabled).
        $this->actingAs($customer)->get('/copilot')->assertOk();

        FeatureFlag::create(['key' => 'financial_copilot', 'name' => 'Copilot', 'enabled' => false]);
        app(FeatureFlagService::class)->forget('financial_copilot');

        $this->actingAs($customer)->get('/copilot')->assertNotFound();

        FeatureFlag::where('key', 'financial_copilot')->update(['enabled' => true]);
        app(FeatureFlagService::class)->forget('financial_copilot');

        $this->actingAs($customer)->get('/copilot')->assertOk();
    }

    // ─── Dashboard metrics ───────────────────────────────────

    public function test_dashboard_metrics_reflect_real_data_with_filters(): void
    {
        User::factory()->create(['created_at' => Carbon::parse('2026-12-20')]);
        User::factory()->create(['created_at' => Carbon::parse('2026-11-02')]);
        User::factory()->create(['created_at' => Carbon::parse('2026-06-15')]);

        $service = app(AdminDashboardService::class);

        $all = $service->overview();
        $this->assertGreaterThanOrEqual(3, $all['total_users']);

        $december = $service->overview(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'));
        $this->assertSame(1, $december['new_registrations']);

        $trend = $service->registrationTrend(12);
        $this->assertCount(12, $trend);
        $this->assertSame(1, $trend['2026-12']);
        $this->assertSame(1, $trend['2026-11']);
    }

    public function test_ai_usage_aggregates_only_counts(): void
    {
        $customer = $this->customer();
        $conversation = \App\Models\AiConversation::create(['user_id' => $customer->id, 'title' => 'Test']);
        AiMessage::create(['ai_conversation_id' => $conversation->id, 'role' => 'user', 'content' => 'Hi']);
        AiMessage::create(['ai_conversation_id' => $conversation->id, 'role' => 'assistant', 'content' => 'Hello', 'metadata' => ['source' => 'offline']]);

        $usage = app(AdminDashboardService::class)->aiUsage();

        $this->assertSame(1, $usage['prompts']);
        $this->assertSame(1, $usage['offline_replies']);
        $this->assertSame(1, $usage['users_using_ai']);
    }

    // ─── Provisioning ─────────────────────────────────────────

    public function test_provision_command_creates_an_admin_without_hardcoded_credentials(): void
    {
        $this->artisan('admin:provision', ['email' => 'new-admin@example.com'])
            ->assertSuccessful();

        $admin = User::where('email', 'new-admin@example.com')->first();
        $this->assertNotNull($admin);
        $this->assertTrue($admin->hasRole('super_admin'));
        $this->assertTrue($admin->must_reset_password);
        $this->assertNotNull($admin->email_verified_at);
    }

    public function test_provision_command_rejects_unknown_roles(): void
    {
        $this->artisan('admin:provision', ['email' => 'x@example.com', '--role' => 'root'])
            ->assertFailed();

        $this->assertDatabaseMissing('users', ['email' => 'x@example.com']);
    }

    public function test_provision_command_promotes_an_existing_user_without_changing_the_password(): void
    {
        $user = User::factory()->create(['email' => 'existing@example.com', 'password' => 'keep-me']);
        $hash = $user->password;

        $this->artisan('admin:provision', ['email' => 'existing@example.com', '--role' => 'auditor'])
            ->assertSuccessful();

        $user->refresh();
        $this->assertTrue($user->hasRole('auditor'));
        $this->assertSame($hash, $user->password);
    }
}
