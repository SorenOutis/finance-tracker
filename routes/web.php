<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AssetController;
use App\Http\Controllers\AssetsController;
use App\Http\Controllers\Auth\LocalLoginController;
use App\Http\Controllers\Auth\SocialAuthenticationController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CopilotController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EnvelopeController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\FinancialGoalController;
use App\Http\Controllers\ForecastController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\IncomeController;
use App\Http\Controllers\InsightsController;
use App\Http\Controllers\LiabilityController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\PaydayController;
use App\Http\Controllers\PaydayScheduleController;
use App\Http\Controllers\PolarWebhookController;
use App\Http\Controllers\PricingController;
use App\Http\Controllers\RecurringTransactionController;
use App\Http\Controllers\RobotsController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SimulatorController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\WalletsController;
use App\Http\Controllers\YearlyController;
use App\Services\CategorySuggestionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::get('/pricing', PricingController::class)->name('pricing');

Route::inertia('/privacy', 'PrivacyPolicy')->name('privacy');

Route::inertia('/terms', 'TermsOfService')->name('terms');

Route::get('/sitemap.xml', [
    SitemapController::class,
    'index',
])->name('sitemap');

Route::get('/robots.txt', [
    RobotsController::class,
    'index',
])->name('robots');

Route::post('webhooks/polar', PolarWebhookController::class)
    ->name('webhooks.polar');

Route::middleware('guest')->group(function () {
    // Local development only: the controller returns 404 outside APP_ENV=local.
    Route::post('local/login', [LocalLoginController::class, 'login'])->name('local.login');
    Route::post('local/register', [LocalLoginController::class, 'register'])->name('local.register');

    Route::get('auth/{provider}/redirect', [SocialAuthenticationController::class, 'redirect'])
        ->whereIn('provider', ['google'])
        ->middleware('throttle:30,1')
        ->name('social.redirect');
    Route::get('auth/{provider}/callback', [SocialAuthenticationController::class, 'callback'])
        ->whereIn('provider', ['google'])
        ->middleware('throttle:10,1')
        ->name('social.callback');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('onboarding', [OnboardingController::class, 'show'])->name('onboarding.show');
    Route::post('onboarding', [OnboardingController::class, 'store'])->name('onboarding.store');
    Route::post('onboarding/complete', [OnboardingController::class, 'complete'])->name('onboarding.complete');
});

Route::middleware(['auth', 'verified', 'onboarded'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::get('yearly', YearlyController::class)->name('yearly');
    Route::get('analytics', AnalyticsController::class)->middleware('feature:advanced_analytics')->name('analytics');
    Route::get('history', HistoryController::class)->name('history');
    Route::get('assets', AssetsController::class)->name('assets');
    Route::get('settings', SettingsController::class)->name('settings');
    Route::get('wallets', WalletsController::class)->name('wallets');
    Route::get('bills', [RecurringTransactionController::class, 'index'])->name('bills');
    Route::get('incomes', [RecurringTransactionController::class, 'incomes'])->name('incomes');
    Route::get('expenses', [ExpenseController::class, 'page'])->name('expenses');

    // ============================================================
    // Financial Intelligence: Copilot, Insights, Forecast, Simulator
    // ============================================================
    Route::get('copilot', [CopilotController::class, 'index'])->middleware('feature:financial_copilot')->name('copilot');
    Route::post('copilot/messages', [CopilotController::class, 'store'])->middleware('feature:financial_copilot')
        ->middleware('throttle:20,1')
        ->name('copilot.messages');
    Route::get('payday', PaydayController::class)->middleware('feature:payday_intelligence')->name('payday');
    Route::post('payday-schedules', [PaydayScheduleController::class, 'store'])->middleware('feature:payday_intelligence')->name('payday-schedules.store');
    Route::patch('payday-schedules/{payday_schedule}', [PaydayScheduleController::class, 'update'])->middleware('feature:payday_intelligence')->name('payday-schedules.update');
    Route::delete('payday-schedules/{payday_schedule}', [PaydayScheduleController::class, 'destroy'])->middleware('feature:payday_intelligence')->name('payday-schedules.destroy');
    Route::delete('copilot/conversations/{conversation}', [CopilotController::class, 'destroy'])->name('copilot.conversations.destroy')->middleware('feature:financial_copilot');
    Route::get('insights', InsightsController::class)->middleware('feature:spending_insights')->name('insights');
    Route::get('forecast', ForecastController::class)->middleware('feature:cashflow_forecast')->name('forecast');
    Route::get('simulator', [SimulatorController::class, 'index'])->middleware('feature:financial_simulator')->name('simulator');
    Route::post('simulator', [SimulatorController::class, 'store'])->name('simulator.store');

    Route::resource('incomes', IncomeController::class)->only(['store', 'destroy']);
    Route::resource('expenses', ExpenseController::class)->only(['store', 'destroy']);
    Route::resource('assets', AssetController::class)->only(['store', 'destroy', 'update']);
    Route::resource('liabilities', LiabilityController::class)->only(['store', 'destroy', 'update']);

    // Accounts (Wallets)
    Route::post('accounts', [AccountController::class, 'store'])->name('accounts.store');
    Route::patch('accounts/{account}', [AccountController::class, 'update'])->name('accounts.update');
    Route::delete('accounts/{account}', [AccountController::class, 'destroy'])->name('accounts.destroy');

    // Budget
    Route::post('budgets', [BudgetController::class, 'store'])->name('budgets.store');

    // Financial Goals
    Route::post('financial-goals', [FinancialGoalController::class, 'store'])->name('financial-goals.store');
    Route::patch('financial-goals/{financial_goal}', [FinancialGoalController::class, 'update'])->name('financial-goals.update');
    Route::delete('financial-goals/{financial_goal}', [FinancialGoalController::class, 'destroy'])->name('financial-goals.destroy');

    // Recurring Transactions
    Route::post('recurring-transactions', [RecurringTransactionController::class, 'store'])->name('recurring-transactions.store');
    Route::patch('recurring-transactions/{recurring_transaction}', [RecurringTransactionController::class, 'update'])->name('recurring-transactions.update');
    Route::delete('recurring-transactions/{recurring_transaction}', [RecurringTransactionController::class, 'destroy'])->name('recurring-transactions.destroy');

    // Export
    Route::get('export/csv', [ExportController::class, 'csv'])->middleware('feature:csv_export')->name('export.csv');

    // ============================================================
    // Enhancement: Custom Categories
    // ============================================================
    Route::get('categories', [CategoryController::class, 'index'])->name('categories');
    Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');
    Route::patch('categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
    Route::delete('categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');
    Route::post('categories/seed-defaults', [CategoryController::class, 'seedDefaults'])->name('categories.seed-defaults');

    // ============================================================
    // Enhancement: Notifications (JSON endpoint)
    // ============================================================
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications');

    // ============================================================
    // Enhancement: Financial Calendar
    // ============================================================
    Route::get('calendar', CalendarController::class)->name('calendar');

    // ============================================================
    // Enhancement: Data Import
    // ============================================================
    Route::get('import', [ImportController::class, 'index'])->middleware('feature:csv_import')->name('import');
    Route::post('import/preview', [ImportController::class, 'preview'])->middleware('feature:csv_import')
        ->middleware('throttle:10,1')
        ->name('import.preview');
    Route::post('import/process', [ImportController::class, 'import'])->middleware('feature:csv_import')
        ->middleware('throttle:5,1')
        ->name('import.process');

    // ============================================================
    // Enhancement: Savings Envelopes
    // ============================================================
    Route::get('envelopes', [EnvelopeController::class, 'index'])->name('envelopes');
    Route::post('envelopes', [EnvelopeController::class, 'store'])->name('envelopes.store');
    Route::patch('envelopes/{envelope}', [EnvelopeController::class, 'update'])->name('envelopes.update');
    Route::delete('envelopes/{envelope}', [EnvelopeController::class, 'destroy'])->name('envelopes.destroy');
    Route::post('envelopes/{envelope}/allocate', [EnvelopeController::class, 'allocate'])->name('envelopes.allocate');
    Route::post('envelopes/{envelope}/withdraw', [EnvelopeController::class, 'withdraw'])->name('envelopes.withdraw');

    // ============================================================
    // Enhancement: AI Category Suggestion (JSON endpoint)
    // ============================================================
    Route::post('suggest-category', function (Request $request) {
        $request->validate([
            'description' => 'required|string|max:500',
            'type' => 'nullable|in:income,expense',
        ]);

        $service = new CategorySuggestionService;
        $suggestion = $service->suggest(
            $request->input('description'),
            $request->input('type')
        );

        return response()->json(['suggestion' => $suggestion]);
    })->middleware('throttle:30,1')->name('suggest-category');

    // ============================================================
    // Enhancement: Receipt Photo Upload
    // ============================================================
    Route::post('expenses/{expense}/receipt', [ExpenseController::class, 'uploadReceipt'])->name('expenses.receipt');
    Route::delete('expenses/{expense}/receipt', [ExpenseController::class, 'deleteReceipt'])->name('expenses.receipt-destroy');
});

require __DIR__.'/settings.php';
