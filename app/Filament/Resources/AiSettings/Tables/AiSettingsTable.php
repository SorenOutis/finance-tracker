<?php

namespace App\Filament\Resources\AiSettings\Tables;

use App\Models\AiSetting;
use App\Rules\PublicHttpsEndpoint;
use App\Services\Ai\AiConfigService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Http;

class AiSettingsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('user.email')
                    ->label('User')
                    ->searchable(),
                TextColumn::make('api_endpoint')
                    ->label('Endpoint')
                    ->formatStateUsing(fn (?string $state): string => $state ? (parse_url($state, PHP_URL_HOST) ?: $state) : 'Default')
                    ->placeholder('Default')
                    ->limit(40),
                TextColumn::make('model')
                    ->searchable(),
                IconColumn::make('is_enabled')
                    ->label('Enabled')
                    ->boolean(),
                TextColumn::make('daily_message_limit')
                    ->label('Daily limit')
                    ->numeric(),
                TextColumn::make('updated_at')
                    ->since()
                    ->label('Updated'),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('testConnection')
                    ->label('Test connection')
                    ->icon('heroicon-o-signal')
                    ->visible(fn (): bool => auth()->user()?->can('ai.providers.test') ?? false)
                    ->requiresConfirmation()
                    ->modalDescription('Sends a lightweight request to the provider. No financial data is sent.')
                    ->action(function (AiSetting $record): void {
                        $settings = app(AiConfigService::class)->settingsFor($record->user);

                        if (! $settings['key']) {
                            Notification::make()->title('No API key configured')->warning()->send();

                            return;
                        }

                        try {
                            $url = rtrim((string) $settings['endpoint'], '/').'/models';
                            $requestOptions = PublicHttpsEndpoint::requestOptions($url);

                            $response = Http::withToken($settings['key'])
                                ->acceptJson()
                                ->timeout(10)
                                ->withoutRedirecting()
                                ->withOptions($requestOptions)
                                ->get($url);

                            $response->status() >= 300 && $response->status() < 400
                                ? Notification::make()->title('Provider returned an unexpected redirect')->danger()->send()
                                : ($response->successful()
                                    ? Notification::make()->title('Connection OK')->success()->send()
                                    : Notification::make()->title('Provider responded with HTTP '.$response->status())->danger()->send());
                        } catch (\Throwable) {
                            Notification::make()->title('Could not reach the provider')->danger()->send();
                        }
                    }),
            ])
            ->toolbarActions([]);
    }
}
