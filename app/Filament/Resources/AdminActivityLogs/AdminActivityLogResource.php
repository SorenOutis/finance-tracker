<?php

namespace App\Filament\Resources\AdminActivityLogs;

use App\Filament\Resources\AdminActivityLogs\Pages\ListAdminActivityLogs;
use App\Filament\Resources\AdminActivityLogs\Tables\AdminActivityLogsTable;
use App\Models\AdminActivityLog;
use BackedEnum;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Read-only audit trail. Records can never be edited or deleted from the UI.
 */
class AdminActivityLogResource extends Resource
{
    protected static ?string $model = AdminActivityLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Security';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Audit log';

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('audit.view') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Audit record')->schema([
                TextEntry::make('admin.email')->label('Administrator')->placeholder('System / CLI'),
                TextEntry::make('action')->badge(),
                TextEntry::make('severity')->badge(),
                TextEntry::make('subject_type')->label('Subject type')->placeholder('-'),
                TextEntry::make('subject_id')->label('Subject ID')->placeholder('-'),
                TextEntry::make('reason')->placeholder('-')->columnSpanFull(),
                TextEntry::make('ip_address')->placeholder('-'),
                TextEntry::make('created_at')->dateTime(),
                TextEntry::make('user_agent')->columnSpanFull()->placeholder('-'),
                TextEntry::make('metadata')
                    ->columnSpanFull()
                    ->formatStateUsing(fn ($state): string => json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '-')
                    ->fontFamily('mono'),
            ])->columns(3),
        ]);
    }

    public static function table(Table $table): Table
    {
        return AdminActivityLogsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAdminActivityLogs::route('/'),
        ];
    }
}
