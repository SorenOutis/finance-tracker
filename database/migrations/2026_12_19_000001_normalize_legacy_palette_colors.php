<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Legacy preset colors mapped to the two-color palette.
     *
     * @var array<string, string>
     */
    private array $colorMap = [
        '#10B981' => '#0f6b52',
        '#14B8A6' => '#0f6b52',
        '#6366F1' => '#0f6b52',
        '#8B5CF6' => '#0f6b52',
        '#3B82F6' => '#0f6b52',
        '#F97316' => '#0f6b52',
        '#007DFE' => '#0f6b52',
        '#00B274' => '#0f6b52',
        '#F59E0B' => '#55605b',
        '#EC4899' => '#55605b',
        '#6B7280' => '#55605b',
        '#003087' => '#55605b',
        '#1E3A5F' => '#55605b',
        '#F7931A' => '#55605b',
        '#EF4444' => '#b93a36',
        '#18181B' => '#2f3834',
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
        // The legacy colors cannot be restored one-to-one.
    }
};
