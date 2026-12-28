<?php

namespace Database\Seeders;

use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->warn('DatabaseSeeder is disabled in production to avoid creating a known test account.');

            return;
        }

        // Create the test user
        $user = User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        // Seed default categories and envelopes for the test user
        $this->call(CategorySeeder::class);
        $this->call(EnvelopeSeeder::class);
        $this->call(SubscriptionPlanSeeder::class);
    }
}
