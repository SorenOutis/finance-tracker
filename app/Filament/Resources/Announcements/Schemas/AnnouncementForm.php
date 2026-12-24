<?php

namespace App\Filament\Resources\Announcements\Schemas;

use App\Models\Announcement;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class AnnouncementForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('title')
                    ->required()
                    ->maxLength(150)
                    ->columnSpanFull(),
                Textarea::make('message')
                    ->required()
                    ->maxLength(2000)
                    ->columnSpanFull(),
                Select::make('type')
                    ->options(array_combine(Announcement::TYPES, array_map('ucfirst', Announcement::TYPES)))
                    ->default('info')
                    ->required(),
                Select::make('status')
                    ->options(array_combine(Announcement::STATUSES, array_map('ucfirst', Announcement::STATUSES)))
                    ->default('draft')
                    ->required()
                    ->helperText('Scheduled items are published automatically inside their start/expiry window.'),
                Select::make('audience')
                    ->options(['all' => 'All users', 'admins' => 'Administrators only'])
                    ->default('all')
                    ->required(),
                DateTimePicker::make('starts_at')
                    ->label('Starts at'),
                DateTimePicker::make('expires_at')
                    ->label('Expires at')
                    ->after('starts_at'),
            ]);
    }
}
