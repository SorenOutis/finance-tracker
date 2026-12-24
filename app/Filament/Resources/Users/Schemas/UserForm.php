<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Password;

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
                TextInput::make('password')
                    ->password()
                    ->revealable()
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->visible(fn (string $operation): bool => $operation === 'create')
                    ->rule(Password::defaults() ?? Password::min(12))
                    ->maxLength(255)
                    ->helperText('At least 12 characters. Share the temporary password securely.'),
                Toggle::make('must_reset_password')
                    ->label('Require password change on first sign-in')
                    ->default(true)
                    ->visible(fn (string $operation): bool => $operation === 'create'),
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
