<?php

namespace App\Filament\Resources\AdminActivityLogs\Tables;

use App\Models\AdminActivityLog;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class AdminActivityLogsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->label('When'),
                TextColumn::make('admin.email')
                    ->label('Administrator')
                    ->placeholder('System')
                    ->searchable(),
                TextColumn::make('action')
                    ->badge()
                    ->searchable(),
                TextColumn::make('severity')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'critical' => 'danger',
                        'warning' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('subject_type')
                    ->label('Subject')
                    ->formatStateUsing(fn (?string $state, $record): string => $state
                        ? class_basename($state).' #'.$record->subject_id
                        : '-')
                    ->toggleable(),
                TextColumn::make('ip_address')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('admin_id')
                    ->label('Administrator')
                    ->relationship('admin', 'email'),
                SelectFilter::make('severity')
                    ->options(array_combine(AdminActivityLog::SEVERITIES, array_map('ucfirst', AdminActivityLog::SEVERITIES))),
                Filter::make('action')
                    ->schema([
                        TextInput::make('action')->label('Action contains'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['action'] ?? null, fn (Builder $q, $action) => $q->where('action', 'like', '%'.$action.'%'))),
                Filter::make('date')
                    ->schema([
                        DatePicker::make('from'),
                        DatePicker::make('until'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '<=', $date))),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->toolbarActions([]);
    }
}
