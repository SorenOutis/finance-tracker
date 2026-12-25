<?php

namespace Tests\Feature;

use App\Filament\Resources\AdminActivityLogs\AdminActivityLogResource;
use App\Filament\Resources\AiSettings\AiSettingResource;
use App\Filament\Resources\FeatureFlags\FeatureFlagResource;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\UserResource;
use App\Models\AdminActivityLog;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AiSetting;
use App\Models\Announcement;
use App\Models\Expense;
use App\Models\FeatureFlag;
use App\Models\PaydaySchedule;
use App\Models\User;
use App\Services\Admin\AdminDashboardService;
use App\Services\Admin\AuditLogger;
use App\Services\Admin\FeatureFlagService;
use Database\Seeders\AdminRolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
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

        $customer = $this->customer();
        AdminActivityLog::query()->delete();
        $this->actingAs($customer);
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
        // The dedicated suspension event replaces the generic update entry.
        $this->assertDatabaseMissing('admin_activity_logs', [
            'action' => 'user.updated',
            'subject_id' => $target->id,
        ]);
    }

    public function test_super_admin_can_create_a_user_from_the_admin_panel(): void
    {
        $admin = $this->admin('super_admin');
        $this->actingAs($admin);
        $auditorRole = Role::findByName('auditor', 'web');

        Livewire::test(ListUsers::class)
            ->callAction('create', data: [
                'name' => 'New Operator',
                'email' => 'new-operator@example.com',
                'password' => 'Strong!Pass#2026',
                'must_reset_password' => true,
                'roles' => [$auditorRole->id],
            ])
            ->assertHasNoFormErrors();

        $created = User::where('email', 'new-operator@example.com')->firstOrFail();
        $this->assertTrue($created->hasRole('auditor'));
        $this->assertTrue($created->must_reset_password);
        $this->assertNotNull($created->email_verified_at);
        $this->assertTrue(\Hash::check('Strong!Pass#2026', $created->password));

        $log = AdminActivityLog::where('action', 'user.created')->where('subject_id', $created->id)->first();
        $this->assertNotNull($log);
        $this->assertContains('email', $log->metadata['changes']);
        $this->assertStringNotContainsString('Strong!Pass#2026', json_encode($log->metadata));
    }

    public function test_admin_user_creation_requires_a_password(): void
    {
        $this->actingAs($this->admin('super_admin'));

        Livewire::test(ListUsers::class)
            ->callAction('create', data: [
                'name' => 'No Password',
                'email' => 'no-password@example.com',
            ])
            ->assertHasFormErrors(['password' => 'required']);

        $this->assertDatabaseMissing('users', ['email' => 'no-password@example.com']);
    }

    public function test_role_changes_from_the_user_edit_page_are_audited(): void
    {
        $admin = $this->admin('super_admin');
        $target = $this->customer();
        $this->actingAs($admin);
        $auditorRole = Role::findByName('auditor', 'web');

        Livewire::test(EditUser::class, ['record' => $target->getRouteKey()])
            ->fillForm(['roles' => [$auditorRole->id]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue($target->fresh()->hasRole('auditor'));
        $log = AdminActivityLog::where('action', 'user.roles_updated')->where('subject_id', $target->id)->first();
        $this->assertNotNull($log);
        $this->assertSame([], $log->metadata['before']);
        $this->assertSame(['auditor'], $log->metadata['after']);
        $this->assertSame('warning', $log->severity);
    }

    public function test_non_super_admins_cannot_edit_or_moderate_super_admin_accounts(): void
    {
        $superAdmin = $this->admin('super_admin');
        $manager = $this->admin('user_manager');
        $customer = $this->customer();

        $this->actingAs($manager);

        $this->assertTrue(UserResource::canEdit($customer));
        $this->assertFalse(UserResource::canEdit($superAdmin));
        $this->assertFalse($manager->can('suspend', $superAdmin));
        $this->assertFalse($manager->can('restore', $superAdmin));
        $this->assertFalse($manager->can('delete', $superAdmin));

        $this->get("/admin/users/{$superAdmin->id}/edit")->assertForbidden();

        $this->actingAs($superAdmin);
        $this->assertTrue(UserResource::canEdit($manager));
        $this->assertTrue($superAdmin->can('suspend', $manager));
    }

    public function test_admin_created_records_stamp_the_acting_administrator(): void
    {
        $admin = $this->admin('super_admin');
        $this->actingAs($admin);

        $flag = FeatureFlag::create(['key' => 'stamped_flag', 'name' => 'Stamped', 'enabled' => true]);
        $flag->update(['enabled' => false]);

        $announcement = Announcement::create([
            'title' => 'Stamped announcement',
            'message' => 'Hello',
            'type' => 'info',
            'status' => 'draft',
            'audience' => 'all',
        ]);

        $this->assertSame($admin->id, $flag->fresh()->created_by);
        $this->assertSame($admin->id, $flag->fresh()->updated_by);
        $this->assertSame($admin->id, $announcement->fresh()->created_by);
    }

    public function test_session_token_changes_do_not_pollute_the_audit_log(): void
    {
        $admin = $this->admin('super_admin');
        $this->actingAs($admin);

        $admin->forceFill(['remember_token' => 'rotated-token'])->save();

        $this->assertDatabaseMissing('admin_activity_logs', [
            'action' => 'user.updated',
            'subject_id' => $admin->id,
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

    public function test_feature_flags_are_enforced_on_payday_schedule_endpoints(): void
    {
        $customer = $this->customer();
        $schedule = PaydaySchedule::create([
            'user_id' => $customer->id,
            'name' => 'Salary',
            'amount' => 2000,
            'frequency' => 'monthly',
            'day_of_month' => 15,
            'next_pay_date' => '2026-12-15',
            'is_active' => true,
        ]);

        // No flag row → existing behavior (enabled).
        $this->actingAs($customer)
            ->post('/payday-schedules', [
                'name' => 'Test',
                'amount' => 100,
                'frequency' => 'monthly',
                'day_of_month' => 1,
                'is_active' => true,
            ])
            ->assertRedirect();

        FeatureFlag::create(['key' => 'payday_intelligence', 'name' => 'Payday', 'enabled' => false]);
        app(FeatureFlagService::class)->forget('payday_intelligence');

        // POST should be blocked when flag disabled
        $this->actingAs($customer)
            ->post('/payday-schedules', [
                'name' => 'Test2',
                'amount' => 100,
                'frequency' => 'monthly',
                'day_of_month' => 1,
                'is_active' => true,
            ])
            ->assertNotFound();

        // PATCH should be blocked when flag disabled
        $this->actingAs($customer)
            ->patch("/payday-schedules/{$schedule->id}", [
                'name' => 'Updated',
                'amount' => 100,
                'frequency' => 'monthly',
                'day_of_month' => 1,
                'is_active' => true,
            ])
            ->assertNotFound();

        // DELETE should be blocked when flag disabled
        $this->actingAs($customer)
            ->delete("/payday-schedules/{$schedule->id}")
            ->assertNotFound();

        // Re-enable and verify it works again
        FeatureFlag::where('key', 'payday_intelligence')->update(['enabled' => true]);
        app(FeatureFlagService::class)->forget('payday_intelligence');

        $this->actingAs($customer)
            ->delete("/payday-schedules/{$schedule->id}")
            ->assertRedirect();
    }

    public function test_feature_flags_are_enforced_on_copilot_conversation_destroy(): void
    {
        $customer = $this->customer();

        // Test with flag enabled (no flag row defaults to enabled).
        $conversation = AiConversation::create([
            'user_id' => $customer->id,
            'title' => 'Test conversation',
        ]);

        // Delete should work when flag enabled.
        $this->actingAs($customer)
            ->delete(route('copilot.conversations.destroy', $conversation))
            ->assertRedirect();

        // Disable flag and verify DELETE is blocked.
        FeatureFlag::create(['key' => 'financial_copilot', 'name' => 'Copilot', 'enabled' => false]);
        app(FeatureFlagService::class)->forget('financial_copilot');

        $this->actingAs($customer)
            ->delete(route('copilot.conversations.destroy', $conversation))
            ->assertNotFound();

        // Re-enable flag and verify DELETE works again.
        FeatureFlag::where('key', 'financial_copilot')->update(['enabled' => true]);
        app(FeatureFlagService::class)->forget('financial_copilot');

        $conversation2 = AiConversation::create([
            'user_id' => $customer->id,
            'title' => 'Test conversation 2',
        ]);

        $this->actingAs($customer)
            ->delete(route('copilot.conversations.destroy', $conversation2))
            ->assertRedirect();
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
        $conversation = AiConversation::create(['user_id' => $customer->id, 'title' => 'Test']);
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
