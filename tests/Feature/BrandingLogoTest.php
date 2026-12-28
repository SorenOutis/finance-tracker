<?php

namespace Tests\Feature;

use App\Filament\Pages\Branding;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\Branding\LogoService;
use Database\Seeders\AdminRolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;
use Tests\TestCase;

class BrandingLogoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed(AdminRolesAndPermissionsSeeder::class);
    }

    private function admin(string $role = 'super_admin'): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->assignRole($role);

        return $user;
    }

    public function test_the_default_logo_is_shared_when_no_logo_is_uploaded(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('brandLogo', asset(LogoService::DEFAULT_ASSET))
            );
    }

    public function test_admin_can_upload_a_logo_that_is_shared_with_users(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        Livewire::test(Branding::class)
            ->fillForm(['logo' => UploadedFile::fake()->image('logo.png', 256, 256)])
            ->call('save')
            ->assertHasNoFormErrors();

        $path = PlatformSetting::query()
            ->where('key', LogoService::SETTING_KEY)
            ->value('value');

        $this->assertNotNull($path);
        Storage::disk('public')->assertExists($path);

        $expectedUrl = Storage::disk('public')->url($path);
        $this->assertNotSame(asset(LogoService::DEFAULT_ASSET), $expectedUrl);

        $this->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('brandLogo', $expectedUrl)
            );
    }

    public function test_admin_can_remove_the_uploaded_logo_to_restore_the_default(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $logoService = app(LogoService::class);

        Livewire::test(Branding::class)
            ->fillForm(['logo' => UploadedFile::fake()->image('logo.png', 128, 128)])
            ->call('save')
            ->assertHasNoFormErrors();

        $path = $logoService->customPath();
        $this->assertNotNull($path);
        Storage::disk('public')->assertExists($path);

        Livewire::test(Branding::class)
            ->call('removeLogo')
            ->assertHasNoFormErrors();

        Storage::disk('public')->assertMissing($path);
        $this->assertNull($logoService->customPath());
        $this->assertSame(asset(LogoService::DEFAULT_ASSET), $logoService->url());
    }

    public function test_saving_a_new_logo_deletes_the_previous_upload(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $logoService = app(LogoService::class);

        Storage::disk('public')->put('branding/first.png', 'first');
        Storage::disk('public')->put('branding/second.png', 'second');

        $logoService->save('branding/first.png', $admin->id);
        $this->assertSame(Storage::disk('public')->url('branding/first.png'), $logoService->url());

        $logoService->save('branding/second.png', $admin->id);

        Storage::disk('public')->assertMissing('branding/first.png');
        Storage::disk('public')->assertExists('branding/second.png');
        $this->assertSame(Storage::disk('public')->url('branding/second.png'), $logoService->url());

        $logoService->remove($admin->id);

        Storage::disk('public')->assertMissing('branding/second.png');
        $this->assertSame(asset(LogoService::DEFAULT_ASSET), $logoService->url());
    }

    public function test_branding_page_requires_settings_permissions(): void
    {
        $this->actingAs($this->admin())
            ->get('/admin/branding')
            ->assertOk()
            ->assertSee('Site logo');

        $this->actingAs($this->admin('user_manager'))
            ->get('/admin/branding')
            ->assertForbidden();

        $this->actingAs($this->admin('auditor'))
            ->get('/admin/branding')
            ->assertOk();

        $this->actingAs($this->admin('auditor'));
        Livewire::test(Branding::class)
            ->fillForm(['logo' => UploadedFile::fake()->image('logo.png', 128, 128)])
            ->call('save')
            ->assertForbidden();
    }
}
