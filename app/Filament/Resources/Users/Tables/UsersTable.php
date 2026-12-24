<?php

namespace App\Filament\Resources\Users\Tables;

use App\Models\User;
use App\Services\Admin\AuditLogger;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('Email address')
                    ->searchable()
                    ->copyable(),
                IconColumn::make('email_verified_at')
                    ->label('Verified')
                    ->boolean()
                    ->getStateUsing(fn (User $record): bool => $record->email_verified_at !== null),
                TextColumn::make('roles.name')
                    ->label('Roles')
                    ->badge()
                    ->placeholder('Customer'),
                IconColumn::make('suspended_at')
                    ->label('Suspended')
                    ->boolean()
                    ->getStateUsing(fn (User $record): bool => $record->isSuspended()),
                TextColumn::make('created_at')
                    ->label('Registered')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('last_login_at')
                    ->label('Last sign-in')
                    ->dateTime()
                    ->placeholder('Never')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('roles')
                    ->label('Role')
                    ->relationship('roles', 'name'),
                TernaryFilter::make('suspended_at')
                    ->label('Suspension')
                    ->nullable(),
                Filter::make('registered')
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
                EditAction::make(),
                self::suspendAction(),
                self::restoreAction(),
                Action::make('sendPasswordReset')
                    ->label('Send password reset')
                    ->icon('heroicon-o-envelope')
                    ->requiresConfirmation()
                    ->visible(fn (User $record): bool => auth()->user()?->can('update', $record) ?? false)
                    ->action(function (User $record): void {
                        $status = Password::broker()->sendResetLink(['email' => $record->email]);
                        AuditLogger::log('user.password_reset_requested', $record, ['status' => $status]);
                        $status === Password::RESET_LINK_SENT
                            ? Notification::make()->title('Password reset email sent')->success()->send()
                            : Notification::make()->title('Could not send the reset email')->danger()->send();
                    }),
                Action::make('revokeSessions')
                    ->label('Revoke sessions')
                    ->icon('heroicon-o-arrow-path-rounded-square')
                    ->requiresConfirmation()
                    ->visible(fn (User $record): bool => $record->id !== auth()->id()
                        && (auth()->user()?->can('update', $record) ?? false))
                    ->action(function (User $record): void {
                        $count = DB::table('sessions')->where('user_id', $record->id)->delete();
                        AuditLogger::log('user.sessions_revoked', $record, ['sessions' => $count]);
                        Notification::make()->title("Revoked {$count} session(s)")->success()->send();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('suspendSelected')
                        ->label('Suspend selected')
                        ->icon('heroicon-o-no-symbol')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->visible(fn (): bool => auth()->user()?->can('users.suspend') ?? false)
                        ->action(function (Collection $records): void {
                            $records->each(fn (User $record) => Gate::authorize('suspend', $record));
                            $records->each(function (User $record): void {
                                $record->forceFill([
                                    'suspended_at' => now(),
                                    'suspension_reason' => 'Suspended in bulk from the admin panel',
                                ])->save();
                                DB::table('sessions')->where('user_id', $record->id)->delete();
                                AuditLogger::log('user.suspended', $record, ['bulk' => true], 'warning');
                            });
                            Notification::make()->title('Selected accounts suspended')->success()->send();
                        }),
                    BulkAction::make('restoreSelected')
                        ->label('Restore selected')
                        ->icon('heroicon-o-arrow-uturn-left')
                        ->requiresConfirmation()
                        ->visible(fn (): bool => auth()->user()?->can('users.restore') ?? false)
                        ->action(function (Collection $records): void {
                            $records->each(fn (User $record) => Gate::authorize('restore', $record));
                            $records->each(function (User $record): void {
                                $record->forceFill([
                                    'suspended_at' => null,
                                    'suspension_reason' => null,
                                ])->save();
                                AuditLogger::log('user.restored', $record);
                            });
                            Notification::make()->title('Selected accounts restored')->success()->send();
                        }),
                ]),
            ]);
    }

    private static function suspendAction(): Action
    {
        return Action::make('suspend')
            ->icon('heroicon-o-no-symbol')
            ->color('danger')
            ->requiresConfirmation()
            ->modalDescription('The account is signed out everywhere. Financial records are preserved.')
            ->schema([
                Textarea::make('reason')
                    ->required()
                    ->maxLength(500),
            ])
            ->visible(fn (User $record): bool => ! $record->isSuspended()
                && (auth()->user()?->can('suspend', $record) ?? false))
            ->action(function (User $record, array $data): void {
                Gate::authorize('suspend', $record);
                $record->forceFill([
                    'suspended_at' => now(),
                    'suspension_reason' => $data['reason'],
                ])->save();
                DB::table('sessions')->where('user_id', $record->id)->delete();
                AuditLogger::log('user.suspended', $record, ['reason' => $data['reason']], 'warning');
                Notification::make()->title('Account suspended')->success()->send();
            });
    }

    private static function restoreAction(): Action
    {
        return Action::make('restore')
            ->icon('heroicon-o-arrow-uturn-left')
            ->requiresConfirmation()
            ->visible(fn (User $record): bool => $record->isSuspended()
                && (auth()->user()?->can('restore', $record) ?? false))
            ->action(function (User $record): void {
                Gate::authorize('restore', $record);
                $record->forceFill([
                    'suspended_at' => null,
                    'suspension_reason' => null,
                ])->save();
                AuditLogger::log('user.restored', $record);
                Notification::make()->title('Account restored')->success()->send();
            });
    }
}
