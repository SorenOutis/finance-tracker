<?php

namespace App\Filament\Resources\SubscriptionPlans\Schemas;

use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class SubscriptionPlanForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(100),
                TextInput::make('slug')
                    ->required()
                    ->maxLength(100)
                    ->unique(ignoreRecord: true),
                TextInput::make('polar_product_id')
                    ->label('Polar product ID')
                    ->maxLength(255)
                    ->unique(ignoreRecord: true)
                    ->helperText('Product ID from the Polar dashboard. Required for online checkout.'),
                Textarea::make('description')
                    ->columnSpanFull()
                    ->maxLength(1000),
                TextInput::make('price')
                    ->numeric()
                    ->minValue(0)
                    ->prefix(match (strtolower((string) config('services.polar.currency', 'usd'))) {
                        'usd' => '$',
                        'php' => '₱',
                        'eur' => '€',
                        'gbp' => '£',
                        default => strtoupper((string) config('services.polar.currency', 'usd')).' ',
                    }),
                Select::make('billing_interval')
                    ->options(['monthly' => 'Monthly', 'yearly' => 'Yearly', 'lifetime' => 'Lifetime'])
                    ->default('monthly')
                    ->required(),
                TextInput::make('trial_text')
                    ->label('Trial text')
                    ->maxLength(100)
                    ->helperText('Shown on the pricing page. Leave empty to hide trial text.'),
                TextInput::make('trial_days')
                    ->label('Trial days')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(365)
                    ->default(0)
                    ->helperText('Days of cardless free trial. Set 0 to disable the trial.'),
                Toggle::make('is_active')
                    ->label('Active')
                    ->default(true),
                TagsInput::make('features')
                    ->placeholder('Add a feature')
                    ->columnSpanFull(),
                KeyValue::make('usage_limits')
                    ->keyLabel('Limit')
                    ->valueLabel('Value')
                    ->columnSpanFull(),
            ])->columns(2);
    }
}
