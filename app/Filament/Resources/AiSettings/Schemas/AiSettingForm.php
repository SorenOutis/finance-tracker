<?php

namespace App\Filament\Resources\AiSettings\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class AiSettingForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Connection')->schema([
                    TextInput::make('user.email')
                        ->label('User')
                        ->disabled()
                        ->dehydrated(false),
                    TextInput::make('api_endpoint')
                        ->label('API base URL')
                        ->url()
                        ->rules(['starts_with:https://'])
                        ->maxLength(255)
                        ->helperText('Must be a public HTTPS endpoint.'),
                    TextInput::make('model')
                        ->required()
                        ->maxLength(120),
                    TextInput::make('api_key')
                        ->label('API key')
                        ->password()
                        ->revealable(false)
                        ->formatStateUsing(fn (): ?string => null)
                        ->dehydrated(fn (?string $state): bool => filled($state))
                        ->placeholder('•••• configured · leave blank to keep')
                        ->helperText('Encrypted at rest. The saved key is never displayed.'),
                ])->columns(2),
                Section::make('Limits')->schema([
                    TextInput::make('timeout')
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(120)
                        ->suffix('seconds'),
                    TextInput::make('max_tokens')
                        ->numeric()
                        ->minValue(50)
                        ->maxValue(16000),
                    TextInput::make('temperature')
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(2)
                        ->step(0.1),
                    TextInput::make('daily_message_limit')
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(10000),
                    Toggle::make('is_enabled')
                        ->label('AI enabled for this user'),
                ])->columns(3),
            ]);
    }
}
