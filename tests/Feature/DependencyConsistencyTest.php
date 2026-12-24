<?php

namespace Tests\Feature;

use Tests\TestCase;

class DependencyConsistencyTest extends TestCase
{
    public function test_admin_panel_dependencies_are_declared_directly_and_locked(): void
    {
        $composer = json_decode((string) file_get_contents(base_path('composer.json')), true);
        $lock = json_decode((string) file_get_contents(base_path('composer.lock')), true);

        $this->assertIsArray($composer);
        $this->assertIsArray($lock);

        $lockedPackages = array_column($lock['packages'] ?? [], 'name');

        foreach (['filament/filament', 'livewire/livewire', 'spatie/laravel-permission'] as $package) {
            $this->assertArrayHasKey($package, $composer['require'] ?? []);
            $this->assertContains($package, $lockedPackages);
        }
    }

    public function test_php_requirement_matches_the_supported_runtime(): void
    {
        $composer = json_decode((string) file_get_contents(base_path('composer.json')), true);

        $this->assertSame('^8.4', $composer['require']['php'] ?? null);
        $this->assertTrue(version_compare(PHP_VERSION, '8.4.0', '>='));
    }
}
