<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Services\Admin\AuditLogger;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    /** @var list<string> */
    protected array $rolesBeforeSave = [];

    /**
     * @return array<int, ViewAction|DeleteAction>
     */
    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }

    protected function beforeSave(): void
    {
        $this->rolesBeforeSave = $this->getRecord()->getRoleNames()->sort()->values()->all();
    }

    protected function afterSave(): void
    {
        $record = $this->getRecord()->fresh();
        $rolesAfter = $record->getRoleNames()->sort()->values()->all();

        if ($rolesAfter !== $this->rolesBeforeSave) {
            AuditLogger::log('user.roles_updated', $record, [
                'before' => $this->rolesBeforeSave,
                'after' => $rolesAfter,
            ], 'warning');
        }
    }
}
