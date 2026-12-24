<?php

namespace App\Filament\Resources\PlatformSettings\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class PlatformSettingsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('group')
            ->columns([
                TextColumn::make('group')
                    ->badge()
                    ->sortable(),
                TextColumn::make('key')
                    ->searchable()
                    ->copyable()
                    ->weight('bold'),
                TextColumn::make('value')
                    ->limit(60)
                    ->placeholder('(empty)'),
                TextColumn::make('updated_at')
                    ->since()
                    ->label('Updated'),
            ])
            ->filters([
                SelectFilter::make('group')
                    ->options([
                        'general' => 'General',
                        'registration' => 'Registration',
                        'security' => 'Security',
                        'notifications' => 'Notifications',
                        'ai' => 'Financial intelligence',
                    ]),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
