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
                Textarea::make('description')
                    ->columnSpanFull()
                    ->maxLength(1000),
                TextInput::make('price')
                    ->numeric()
                    ->minValue(0)
                    ->prefix(strtolower((string) config('services.stripe.currency', 'usd')) === 'php' ? '₱' : '$'),
                Select::make('billing_interval')
                    ->options(['monthly' => 'Monthly', 'yearly' => 'Yearly', 'lifetime' => 'Lifetime'])
                    ->default('monthly')
                    ->required(),
                TagsInput::make('features')
                    ->placeholder('Add a feature')
                    ->columnSpanFull(),
                KeyValue::make('usage_limits')
                    ->keyLabel('Limit')
                    ->valueLabel('Value')
                    ->columnSpanFull(),
                Toggle::make('is_active')
                    ->label('Active')
                    ->default(true),
            ])->columns(2);
    }
}
