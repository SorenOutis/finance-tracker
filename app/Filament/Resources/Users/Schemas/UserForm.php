<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

/**
 * Administrative edits are limited to account metadata. Financial records,
 * passwords and security secrets are never editable here.
 */
class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),
                TextInput::make('email')
                    ->label('Email address')
                    ->email()
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
                Select::make('roles')
                    ->relationship('roles', 'name')
                    ->multiple()
                    ->preload()
                    ->label('Roles')
                    ->helperText('Only super admins can change roles.')
                    ->visible(fn (): bool => (bool) auth()->user()?->isSuperAdmin())
                    ->disabled(
                        fn (?User $record): bool => $record !== null
                            && $record->isSuperAdmin()
                            && User::role('super_admin')->count() <= 1,
                    )
                    ->searchable(),
            ]);
    }
}
