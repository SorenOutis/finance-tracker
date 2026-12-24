<?php

namespace App\Filament\Widgets;

use App\Services\Admin\AdminDashboardService;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Carbon;

class PlatformStatsOverview extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        [$from, $to] = $this->range();
        $metrics = app(AdminDashboardService::class)->overview($from, $to);

        return [
            Stat::make('Total users', number_format($metrics['total_users']))
                ->description('All registered accounts')
                ->icon('heroicon-o-users'),
            Stat::make('Active users', number_format($metrics['active_users_30d']))
                ->description('Signed in within 30 days')
                ->color('primary')
                ->icon('heroicon-o-bolt'),
            Stat::make('New registrations', number_format($metrics['new_registrations']))
                ->description($this->rangeLabel())
                ->icon('heroicon-o-user-plus'),
            Stat::make('Verified accounts', number_format($metrics['verified_users']))
                ->description('Email verified')
                ->icon('heroicon-o-check-badge'),
            Stat::make('Suspended', number_format($metrics['suspended_users']))
                ->description('Accounts on hold')
                ->color($metrics['suspended_users'] > 0 ? 'warning' : 'gray')
                ->icon('heroicon-o-no-symbol'),
            Stat::make('AI requests', number_format($metrics['ai_requests']))
                ->description('Copilot prompts · '.$this->rangeLabel())
                ->icon('heroicon-o-sparkles'),
            Stat::make('Transactions recorded', number_format($metrics['transactions_recorded']))
                ->description('Aggregate count only')
                ->icon('heroicon-o-arrows-right-left'),
        ];
    }

    /**
     * @return array{0:?Carbon,1:?Carbon}
     */
    private function range(): array
    {
        $period = $this->filters['period'] ?? '30d';

        return match ($period) {
            'today' => [today(), today()],
            '7d' => [now()->subDays(6), now()],
            '90d' => [now()->subDays(89), now()],
            'custom' => [
                filled($this->filters['from'] ?? null) ? Carbon::parse($this->filters['from']) : null,
                filled($this->filters['to'] ?? null) ? Carbon::parse($this->filters['to']) : null,
            ],
            default => [now()->subDays(29), now()],
        };
    }

    private function rangeLabel(): string
    {
        $period = $this->filters['period'] ?? '30d';

        return match ($period) {
            'today' => 'Today',
            '7d' => 'Last 7 days',
            '90d' => 'Last 90 days',
            'custom' => 'Custom range',
            default => 'Last 30 days',
        };
    }
}
