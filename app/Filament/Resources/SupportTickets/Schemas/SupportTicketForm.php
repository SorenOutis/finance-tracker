<?php

namespace App\Filament\Resources\SupportTickets\Schemas;

use App\Models\SupportTicket;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class SupportTicketForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Ticket')->schema([
                    TextInput::make('ticket_number')
                        ->required()
                        ->maxLength(40)
                        ->unique(ignoreRecord: true)
                        ->default(fn (): string => 'TKT-'.now()->format('Ymd').'-'.strtoupper(substr(bin2hex(random_bytes(3)), 0, 6))),
                    Select::make('user_id')
                        ->label('Customer')
                        ->relationship('user', 'email')
                        ->searchable()
                        ->preload(),
                    TextInput::make('subject')
                        ->required()
                        ->maxLength(200)
                        ->columnSpanFull(),
                    Textarea::make('description')
                        ->required()
                        ->maxLength(5000)
                        ->columnSpanFull(),
                ])->columns(2),
                Section::make('Handling')->schema([
                    Select::make('category')
                        ->options(array_combine(SupportTicket::CATEGORIES, array_map(fn ($c) => str($c)->replace('_', ' ')->title(), SupportTicket::CATEGORIES)))
                        ->default('other')
                        ->required(),
                    Select::make('priority')
                        ->options(array_combine(SupportTicket::PRIORITIES, array_map('ucfirst', SupportTicket::PRIORITIES)))
                        ->default('normal')
                        ->required(),
                    Select::make('status')
                        ->options(array_combine(SupportTicket::STATUSES, array_map(fn ($s) => str($s)->replace('_', ' ')->title(), SupportTicket::STATUSES)))
                        ->default('open')
                        ->required(),
                    Select::make('assigned_to')
                        ->label('Assigned administrator')
                        ->relationship('assignee', 'email')
                        ->searchable()
                        ->preload(),
                    Textarea::make('resolution_notes')
                        ->maxLength(5000)
                        ->columnSpanFull(),
                ])->columns(2),
            ]);
    }
}
