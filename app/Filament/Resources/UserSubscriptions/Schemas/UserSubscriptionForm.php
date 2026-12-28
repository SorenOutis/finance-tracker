<?php

namespace App\Filament\Resources\UserSubscriptions\Schemas;

use App\Models\UserSubscription;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class UserSubscriptionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Subscription')->schema([
                    Select::make('user_id')
                        ->label('Customer')
                        ->relationship('user', 'email')
                        ->searchable()
                        ->preload()
                        ->required(),
                    Select::make('subscription_plan_id')
                        ->label('Plan')
                        ->relationship('plan', 'name')
                        ->searchable()
                        ->preload()
                        ->required(),
                    Select::make('status')
                        ->options(array_combine(UserSubscription::STATUSES, array_map('ucfirst', UserSubscription::STATUSES)))
                        ->default('active')
                        ->required(),
                    DateTimePicker::make('starts_at'),
                    DateTimePicker::make('renews_at'),
                    DateTimePicker::make('canceled_at'),
                ])->columns(2),
                Section::make('Payment')
                    ->description('Synced from Polar checkout and webhooks. Polar IDs are read-only.')
                    ->schema([
                        TextInput::make('payment_provider_reference')
                            ->maxLength(255),
                        TextInput::make('polar_subscription_id')
                            ->label('Polar subscription ID')
                            ->disabled()
                            ->dehydrated(false),
                        TextInput::make('polar_checkout_id')
                            ->label('Polar checkout ID')
                            ->disabled()
                            ->dehydrated(false),
                    ])->columns(2),
            ]);
    }
}
