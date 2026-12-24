<?php

namespace App\Filament\Pages;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Schema;

class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('period')
                ->label('Date range')
                ->options([
                    'today' => 'Today',
                    '7d' => 'Last 7 days',
                    '30d' => 'Last 30 days',
                    '90d' => 'Last 90 days',
                    'custom' => 'Custom range',
                ])
                ->default('30d')
                ->live(),
            DatePicker::make('from')
                ->label('From')
                ->visible(fn ($get): bool => $get('period') === 'custom'),
            DatePicker::make('to')
                ->label('To')
                ->visible(fn ($get): bool => $get('period') === 'custom'),
        ]);
    }
}
