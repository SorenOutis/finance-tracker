<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $indexes = [
            ['incomes', ['user_id', 'date']],
            ['expenses', ['user_id', 'date']],
            ['recurring_transactions', ['user_id', 'type', 'is_active']],
            ['financial_goals', ['user_id']],
        ];

        foreach ($indexes as [$table, $columns]) {
            if (! Schema::hasIndex($table, $columns)) {
                Schema::table($table, function (Blueprint $blueprint) use ($columns) {
                    $blueprint->index($columns);
                });
            }
        }
    }

    public function down(): void
    {
        $indexes = [
            ['incomes', ['user_id', 'date']],
            ['expenses', ['user_id', 'date']],
            ['recurring_transactions', ['user_id', 'type', 'is_active']],
            ['financial_goals', ['user_id']],
        ];

        foreach ($indexes as [$table, $columns]) {
            if (Schema::hasIndex($table, $columns)) {
                Schema::table($table, function (Blueprint $blueprint) use ($columns) {
                    $blueprint->dropIndex($columns);
                });
            }
        }
    }
};
