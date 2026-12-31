<?php

use App\Http\Controllers\Settings\AiSettingsController;
use App\Http\Controllers\Settings\BillingController;
use App\Http\Controllers\Settings\CurrencyController;
use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\TransactionPinController;
use App\Http\Controllers\Settings\TwoFactorAuthenticationController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile')->name('settings');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/password', [PasswordController::class, 'edit'])->name('user-password.edit');

    Route::put('settings/password', [PasswordController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/Appearance')->name('appearance.edit');

    Route::get('settings/currency', [CurrencyController::class, 'edit'])->name('settings.currency.edit');
    Route::patch('settings/currency', [CurrencyController::class, 'update'])
        ->middleware('throttle:20,1')
        ->name('settings.currency.update');

    Route::get('settings/ai', [AiSettingsController::class, 'edit'])->name('settings.ai.edit');
    Route::patch('settings/ai', [AiSettingsController::class, 'update'])
        ->middleware('throttle:20,1')
        ->name('settings.ai.update');
    Route::delete('settings/ai/key', [AiSettingsController::class, 'destroyKey'])
        ->middleware('throttle:20,1')
        ->name('settings.ai.key.destroy');

    Route::get('settings/billing', [BillingController::class, 'index'])->name('billing.index');
    Route::post('settings/billing/checkout', [BillingController::class, 'checkout'])
        ->middleware('throttle:10,1')
        ->name('billing.checkout');
    Route::post('settings/billing/trial', [BillingController::class, 'startTrial'])
        ->middleware('throttle:10,1')
        ->name('billing.trial');
    Route::get('settings/billing/checkout/success', [BillingController::class, 'success'])
        ->name('billing.checkout.success');
    Route::get('settings/billing/checkout/cancel', [BillingController::class, 'cancel'])
        ->name('billing.checkout.cancel');
    Route::post('settings/billing/portal', [BillingController::class, 'portal'])
        ->middleware('throttle:10,1')
        ->name('billing.portal');
    Route::delete('settings/billing/subscription', [BillingController::class, 'destroy'])
        ->middleware('throttle:10,1')
        ->name('billing.subscription.destroy');

    Route::get('settings/two-factor', [TwoFactorAuthenticationController::class, 'show'])
        ->name('two-factor.show');

    Route::get('settings/transaction-pin', [TransactionPinController::class, 'edit'])
        ->name('transaction-pin.edit');
    Route::put('settings/transaction-pin', [TransactionPinController::class, 'update'])
        ->middleware(['password.confirm', 'throttle:transaction-pin'])
        ->name('transaction-pin.update');
    Route::delete('settings/transaction-pin', [TransactionPinController::class, 'destroy'])
        ->middleware(['password.confirm', 'throttle:transaction-pin'])
        ->name('transaction-pin.destroy');
});
