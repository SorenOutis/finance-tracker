<?php

namespace App\Filament\Resources\AiSettings;

use App\Filament\Resources\AiSettings\Pages\EditAiSetting;
use App\Filament\Resources\AiSettings\Pages\ListAiSettings;
use App\Filament\Resources\AiSettings\Schemas\AiSettingForm;
use App\Filament\Resources\AiSettings\Tables\AiSettingsTable;
use App\Models\AiSetting;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Reuses the existing per-user AI configuration (ai_settings).
 * Keys are encrypted at rest and are never displayed.
 */
class AiSettingResource extends Resource
{
    protected static ?string $model = AiSetting::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|UnitEnum|null $navigationGroup = 'AI Operations';

    protected static ?string $navigationLabel = 'AI providers';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'model';

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('ai.providers.view') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return auth()->user()?->can('ai.providers.manage') ?? false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return AiSettingForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AiSettingsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAiSettings::route('/'),
            'edit' => EditAiSetting::route('/{record}/edit'),
        ];
    }
}
