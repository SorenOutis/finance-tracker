<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Finance\CurrencyService;
use App\Services\Finance\FinancialSnapshotService;
use App\Services\Finance\LocalClock;
use App\Services\Finance\Money;
use App\Services\Finance\SimulationService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SimulatorController extends Controller
{
    public function __construct(
        private readonly SimulationService $simulations,
        private readonly FinancialSnapshotService $snapshots,
        private readonly CurrencyService $currency,
    ) {}

    public function index(Request $request)
    {
        return $this->renderPage($request->user(), [
            'months' => 12,
            'monthly_savings' => 0,
            'income_change_percent' => 0,
            'expense_change_percent' => 0,
            'one_time_purchase' => 0,
            'extra_debt_payment' => 0,
            'category_cut' => 0,
            'category_cut_category' => '',
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'months' => ['required', 'integer', 'min:1', 'max:60'],
            'monthly_savings' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'income_change_percent' => ['nullable', 'numeric', 'min:-100', 'max:500'],
            'expense_change_percent' => ['nullable', 'numeric', 'min:-100', 'max:500'],
            'one_time_purchase' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'extra_debt_payment' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'category_cut' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'category_cut_category' => ['nullable', 'string', 'max:100'],
        ]);

        return $this->renderPage($request->user(), [
            'months' => (int) $validated['months'],
            'monthly_savings' => (float) ($validated['monthly_savings'] ?? 0),
            'income_change_percent' => (float) ($validated['income_change_percent'] ?? 0),
            'expense_change_percent' => (float) ($validated['expense_change_percent'] ?? 0),
            'one_time_purchase' => (float) ($validated['one_time_purchase'] ?? 0),
            'extra_debt_payment' => (float) ($validated['extra_debt_payment'] ?? 0),
            'category_cut' => (float) ($validated['category_cut'] ?? 0),
            'category_cut_category' => (string) ($validated['category_cut_category'] ?? ''),
        ]);
    }

    /**
     * @param  array<string, mixed>  $inputs
     */
    private function renderPage(User $user, array $inputs)
    {
        $asOf = LocalClock::now();
        $snapshot = $this->snapshots->build($user, $asOf);
        $simulation = $this->simulations->simulate($user, $inputs, $asOf);
        $base = $snapshot['currency'];

        return Inertia::render('Simulator', [
            'inputs' => $inputs,
            'categories' => array_map(fn ($category) => $category['category'], $snapshot['categories']['current']),
            'baseline' => [
                'balance' => $snapshot['balance']['total'],
                'monthly_income' => $snapshot['month']['projected_income'],
                'monthly_expenses' => $snapshot['month']['projected_expense'],
                'recorded_income' => $snapshot['month']['actual_income'],
                'recorded_expenses' => $snapshot['month']['actual_expense'],
                'month' => $snapshot['month']['label'],
                'has_history' => $snapshot['stats']['has_transaction_history'],
            ],
            'simulation' => $simulation,
            'currency' => [
                'code' => $base,
                'symbol' => $this->currency->symbol($base),
                'decimals' => Money::decimals($base),
            ],
        ]);
    }
}
