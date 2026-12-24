<?php

namespace App\Filament\Resources\SupportTickets\Tables;

use App\Models\SupportTicket;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class SupportTicketsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('ticket_number')
                    ->label('Ticket')
                    ->searchable()
                    ->copyable(),
                TextColumn::make('subject')
                    ->limit(40)
                    ->searchable(),
                TextColumn::make('user.email')
                    ->label('Customer')
                    ->placeholder('-')
                    ->toggleable(),
                TextColumn::make('category')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => str($state)->replace('_', ' ')->title()),
                TextColumn::make('priority')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'urgent' => 'danger',
                        'high' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'open' => 'warning',
                        'in_progress' => 'info',
                        'resolved' => 'success',
                        'closed' => 'gray',
                        default => 'gray',
                    }),
                TextColumn::make('assignee.email')
                    ->label('Assigned')
                    ->placeholder('Unassigned')
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(array_combine(SupportTicket::STATUSES, array_map(fn ($s) => str($s)->replace('_', ' ')->title(), SupportTicket::STATUSES))),
                SelectFilter::make('priority')
                    ->options(array_combine(SupportTicket::PRIORITIES, array_map('ucfirst', SupportTicket::PRIORITIES))),
                SelectFilter::make('category')
                    ->options(array_combine(SupportTicket::CATEGORIES, array_map(fn ($c) => str($c)->replace('_', ' ')->title(), SupportTicket::CATEGORIES))),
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
