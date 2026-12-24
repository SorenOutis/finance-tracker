<?php

namespace App\Filament\Resources\PlatformSettings\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class PlatformSettingForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('key')
                    ->required()
                    ->maxLength(100)
                    ->unique(ignoreRecord: true)
                    ->helperText('Dot notation, e.g. general.support_email'),
                Select::make('group')
                    ->options([
                        'general' => 'General',
                        'registration' => 'Registration',
                        'security' => 'Security',
                        'notifications' => 'Notifications',
                        'ai' => 'Financial intelligence',
                    ])
                    ->default('general')
                    ->required(),
                Textarea::make('value')
                    ->rows(3)
                    ->columnSpanFull(),
            ])->columns(2);
    }
}
