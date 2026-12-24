<?php

namespace App\Filament\Widgets;

use App\Services\Admin\SystemHealthService;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class SystemHealthWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 4;

    protected function getStats(): array
    {
        $checks = app(SystemHealthService::class)->checks();

        return array_map(function (array $check): Stat {
            $color = match ($check['status']) {
                'ok' => 'success',
                'warning' => 'warning',
                default => 'danger',
            };

            return Stat::make($check['label'], ucfirst($check['status']))
                ->description($check['detail'])
                ->color($color);
        }, array_values($checks));
    }
}
