<?php

namespace App\Filament\Widgets;

use App\Services\Admin\AdminDashboardService;
use Filament\Widgets\ChartWidget;

class AiPromptTrendChart extends ChartWidget
{
    protected ?string $heading = 'AI prompts · last 12 months';

    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 1;

    protected function getData(): array
    {
        $trend = app(AdminDashboardService::class)->aiPromptTrend();

        return [
            'datasets' => [
                [
                    'label' => 'Copilot prompts',
                    'data' => array_values($trend),
                ],
            ],
            'labels' => array_keys($trend),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
