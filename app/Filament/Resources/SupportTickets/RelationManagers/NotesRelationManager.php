<?php

namespace App\Filament\Resources\SupportTickets\RelationManagers;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class NotesRelationManager extends RelationManager
{
    protected static string $relationship = 'notes';

    protected static ?string $title = 'Internal notes';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Textarea::make('note')
                    ->required()
                    ->maxLength(5000)
                    ->rows(4)
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('note')
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('note')
                    ->wrap()
                    ->searchable(),
                TextColumn::make('author.email')
                    ->label('Author')
                    ->placeholder('System'),
                TextColumn::make('created_at')
                    ->label('Added')
                    ->since(),
            ])
            ->filters([
                //
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Add internal note')
                    ->mutateDataUsing(fn (array $data): array => [
                        ...$data,
                        'author_id' => auth()->id(),
                    ]),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->requiresConfirmation(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
