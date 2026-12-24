<?php

namespace App\Filament\Resources\FeatureFlags\Schemas;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class FeatureFlagForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('key')
                    ->required()
                    ->maxLength(100)
                    ->unique(ignoreRecord: true)
                    ->helperText('Used by the backend, e.g. financial_copilot'),
                TextInput::make('name')
                    ->required()
                    ->maxLength(150),
                Textarea::make('description')
                    ->columnSpanFull()
                    ->maxLength(500),
                Toggle::make('enabled')
                    ->label('Enabled')
                    ->helperText('When off, matching customer routes return 404.')
                    ->required(),
            ]);
    }
}
