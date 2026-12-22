<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Old palette colors mapped to the cream/beige palette.
     *
     * @var array<string, string>
     */
    private array $colorMap = [
        '#0F6B52' => '#3c4d3d',
        '#55605B' => '#6d7767',
        '#2F3834' => '#304333',
        '#14B8A6' => '#c9a227',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $tables = [
            'categories',
            'envelopes',
            'financial_goals',
            'accounts',
            'recurring_transactions',
        ];

        foreach ($tables as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'color')) {
                continue;
            }

            DB::table($table)
                ->whereNotNull('color')
                ->orderBy('id')
                ->each(function (object $row) use ($table): void {
                    $next = $this->colorMap[strtoupper((string) $row->color)] ?? null;

                    if ($next !== null && $next !== $row->color) {
                        DB::table($table)
                            ->where('id', $row->id)
                            ->update(['color' => $next]);
                    }
                });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // The old palette colors cannot be restored one-to-one.
    }
};
