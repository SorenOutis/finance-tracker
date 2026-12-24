<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Models\AiConversation;
use App\Models\SupportTicket;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;

/**
 * Metadata-only detail view. Customer financial records are intentionally
 * not exposed to administrators here.
 */
class UserInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('User')->tabs([
                    Tab::make('Overview')->schema([
                        TextEntry::make('name'),
                        TextEntry::make('email')->label('Email address'),
                        TextEntry::make('email_verified_at')
                            ->label('Email verified')
                            ->dateTime()
                            ->placeholder('Not verified'),
                        TextEntry::make('created_at')
                            ->label('Registered')
                            ->dateTime(),
                        TextEntry::make('roles.name')
                            ->label('Roles')
                            ->badge()
                            ->placeholder('No roles'),
                        TextEntry::make('base_currency')
                            ->label('Base currency')
                            ->placeholder('PHP'),
                    ]),
                    Tab::make('Security')->schema([
                        TextEntry::make('last_login_at')
                            ->label('Last sign-in')
                            ->dateTime()
                            ->placeholder('Never'),
                        TextEntry::make('two_factor_confirmed_at')
                            ->label('Two-factor')
                            ->formatStateUsing(fn ($state): string => $state ? 'Enabled' : 'Not enabled')
                            ->badge()
                            ->color(fn ($state): string => $state ? 'success' : 'gray'),
                        TextEntry::make('must_reset_password')
                            ->label('Must reset password')
                            ->formatStateUsing(fn ($state): string => $state ? 'Yes' : 'No'),
                        TextEntry::make('suspended_at')
                            ->label('Suspended')
                            ->dateTime()
                            ->placeholder('Active'),
                        TextEntry::make('suspension_reason')
                            ->label('Suspension reason')
                            ->placeholder('-'),
                    ]),
                    Tab::make('Activity')->schema([
                        TextEntry::make('ai_conversations')
                            ->label('Copilot conversations')
                            ->state(fn ($record): int => AiConversation::query()->where('user_id', $record->id)->count()),
                        TextEntry::make('support_tickets')
                            ->label('Support tickets')
                            ->state(fn ($record): int => SupportTicket::query()->where('user_id', $record->id)->count()),
                        TextEntry::make('updated_at')
                            ->label('Last account update')
                            ->dateTime(),
                    ])->visible(fn (): bool => (bool) auth()->user()?->can('users.view')),
                ]),
            ]);
    }
}
