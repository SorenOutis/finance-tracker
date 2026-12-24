<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class ProductionSecurityTest extends TestCase
{
    public function test_production_hardening_disables_debug_and_forces_https_and_secure_cookies(): void
    {
        $this->app['env'] = 'production';

        (new AppServiceProvider($this->app))->hardenProduction();

        $this->assertFalse((bool) config('app.debug'));
        $this->assertTrue((bool) config('session.secure'));
        $this->assertStringStartsWith('https://', URL::to('/dashboard'));
    }

    public function test_production_hardening_does_not_change_local_or_testing_settings(): void
    {
        config(['app.debug' => true, 'session.secure' => false]);
        $this->app['env'] = 'testing';

        (new AppServiceProvider($this->app))->hardenProduction();

        $this->assertTrue((bool) config('app.debug'));
        $this->assertFalse((bool) config('session.secure'));
        $this->assertStringStartsWith('http://', URL::to('/dashboard'));
    }
}
