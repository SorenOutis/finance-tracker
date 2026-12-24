<?php

namespace App\Services\Admin;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Expense;
use App\Models\Income;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Real platform metrics for the admin dashboard.
 * Aggregate counts only - never personal financial amounts or details.
 */
class AdminDashboardService
{
    /**
     * @return array<string, int>
     */
    public function overview(?CarbonInterface $from = null, ?CarbonInterface $to = null): array
    {
        $inRange = fn (Builder|\Illuminate\Database\Eloquent\Builder $query) => $query
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from->copy()->startOfDay()))
            ->when($to, fn ($q) => $q->where('created_at', '<=', $to->copy()->endOfDay()));

        return [
            'total_users' => User::query()->count(),
            // Defined as: signed in within the last 30 days (last_login_at).
            'active_users_30d' => User::query()->where('last_login_at', '>=', now()->subDays(30))->count(),
            'new_registrations' => $inRange(User::query())->count(),
            'suspended_users' => User::query()->whereNotNull('suspended_at')->count(),
            'verified_users' => User::query()->whereNotNull('email_verified_at')->count(),
            'ai_requests' => $inRange(AiMessage::query()->where('role', 'user'))->count(),
            'ai_conversations' => AiConversation::query()->count(),
            'transactions_recorded' => Income::query()->count() + Expense::query()->count(),
        ];
    }

    /**
     * Monthly registration counts for the last N months (oldest first).
     *
     * @return array<string, int>
     */
    public function registrationTrend(int $months = 12): array
    {
        return $this->monthlyCounts('users', 'created_at', $months);
    }

    /**
     * Monthly AI prompt counts for the last N months (oldest first).
     *
     * @return array<string, int>
     */
    public function aiPromptTrend(int $months = 12): array
    {
        return $this->monthlyCounts('ai_messages', 'created_at', $months, ['role' => 'user']);
    }

    /**
     * AI operations counters. Token/latency/cost data is not stored by the
     * application, so it is intentionally not reported here.
     *
     * @return array<string, int>
     */
    public function aiUsage(): array
    {
        return [
            'prompts' => AiMessage::query()->where('role', 'user')->count(),
            'replies' => AiMessage::query()->where('role', 'assistant')->count(),
            'ai_replies' => AiMessage::query()->where('role', 'assistant')->where('metadata', 'like', '%"source":"ai"%')->count(),
            'offline_replies' => AiMessage::query()->where('role', 'assistant')->where('metadata', 'like', '%"source":"offline"%')->count(),
            'users_using_ai' => AiConversation::query()->distinct()->count('user_id'),
        ];
    }

    /**
     * @param  array<string, mixed>  $where
     * @return array<string, int>
     */
    private function monthlyCounts(string $table, string $column, int $months, array $where = []): array
    {
        $start = now()->startOfMonth()->subMonths($months - 1)->startOfMonth();
        $driver = DB::connection()->getDriverName();
        $expression = match ($driver) {
            'sqlite' => "strftime('%Y-%m', {$column})",
            'pgsql' => "to_char({$column}, 'YYYY-MM')",
            default => "DATE_FORMAT({$column}, '%Y-%m')",
        };

        $query = DB::table($table)
            ->where($column, '>=', $start)
            ->selectRaw("{$expression} as month, count(*) as total")
            ->groupBy('month');

        foreach ($where as $key => $value) {
            $query->where($key, $value);
        }

        $counts = $query->pluck('total', 'month');

        $result = [];
        for ($i = 0; $i < $months; $i++) {
            $month = $start->copy()->addMonths($i)->format('Y-m');
            $result[$month] = (int) ($counts[$month] ?? 0);
        }

        return $result;
    }
}
