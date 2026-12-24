<?php

namespace App\Filament\Widgets;

use App\Services\Admin\AdminDashboardService;
use Filament\Widgets\ChartWidget;

class RegistrationTrendChart extends ChartWidget
{
    protected ?string $heading = 'Registrations · last 12 months';

    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 1;

    protected function getData(): array
    {
        $trend = app(AdminDashboardService::class)->registrationTrend();

        return [
            'datasets' => [
                [
                    'label' => 'New users',
                    'data' => array_values($trend),
                    'fill' => 'start',
                ],
            ],
            'labels' => array_keys($trend),
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
