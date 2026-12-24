<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CategoryTimestampMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_23_105517_add_updated_at_to_categories_table.php';

    public function test_migration_adds_updated_at_column_when_missing(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('updated_at');
        });

        $this->assertFalse(Schema::hasColumn('categories', 'updated_at'));

        $migration = require database_path(self::MIGRATION);
        $migration->up();

        $this->assertTrue(Schema::hasColumn('categories', 'updated_at'));

        $user = User::factory()->create();
        $category = Category::create([
            'user_id' => $user->id,
            'name' => 'Restored Timestamp Category',
            'type' => 'expense',
        ]);

        $this->assertNotNull($category->fresh()->updated_at);
    }

    public function test_migration_is_idempotent_when_updated_at_already_exists(): void
    {
        $this->assertTrue(Schema::hasColumn('categories', 'updated_at'));

        $migration = require database_path(self::MIGRATION);
        $migration->up();
        $migration->up();

        $this->assertTrue(Schema::hasColumn('categories', 'updated_at'));
    }
}
