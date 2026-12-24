<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    /**
     * @return array<int, CreateAction>
     */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->after(function (User $record): void {
                    // Accounts created by an administrator are trusted and ready
                    // to sign in once they choose a new password.
                    $record->forceFill(['email_verified_at' => now()])->saveQuietly();
                }),
        ];
    }
}
