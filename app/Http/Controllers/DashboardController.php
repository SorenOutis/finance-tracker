<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\FinancialGoal;
use App\Models\Income;
use App\Models\RecurringTransaction;
use App\Models\User;
use App\Services\Ai\AiConfigService;
use App\Services\Finance\CurrencyService;
use App\Services\Finance\FinancialIntelligenceEngine;
use App\Services\Finance\LocalClock;
use App\Services\Finance\Money;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function __construct(
        private readonly FinancialIntelligenceEngine $engine,
        private readonly CurrencyService $currency,
        private readonly AiConfigService $aiConfig,
    ) {}

    public function __invoke(Request $request)
    {
        /** @var User $user */
        $user = $request->user();
        $selectedDate = $request->query('date') ? Carbon::parse($request->query('date')) : LocalClock::now();
        $startOfMonth = $selectedDate->copy()->startOfMonth();
        $endOfMonth = $selectedDate->copy()->endOfMonth();

        $overview = $this->engine->overview($user, $selectedDate, 4, 30);
        $snapshot = $overview['snapshot'];
        $forecast = $overview['forecast'];
        $insights = $overview['insights'];
        $payday = $overview['payday'];
        $base = $snapshot['currency'];
        $symbol = $this->currency->symbol($base);

        $accountCurrencyMap = Account::where('user_id', $user->id)
            ->pluck('currency', 'id')
            ->map(fn ($code) => strtoupper((string) ($code ?: $base)))
            ->all();

        $convertToBase = function (float|string|null $amount, ?int $accountId, ?string $storedCurrency = null) use ($user, $base, $accountCurrencyMap): ?int {
            $code = strtoupper(trim((string) ($storedCurrency ?: '')));
            if ($code === '') {
                $code = $accountCurrencyMap[$accountId] ?? $base;
            }

            return $this->currency->convertCents($user, Money::toCents($amount), $code, $base);
        };

        $incomes = Income::where('user_id', $user->id)
            ->whereBetween('date', [$startOfMonth, $endOfMonth])
            ->orderBy('date', 'desc')
            ->get();

        $expenses = Expense::where('user_id', $user->id)
            ->whereBetween('date', [$startOfMonth, $endOfMonth])
            ->orderBy('date', 'desc')
            ->get();

        // Daily spending (converted to base currency).
        $daysInMonth = $startOfMonth->daysInMonth;
        $dailySpending = [];
        $dailyCents = [];
        $convertedExpenses = [];
        $totalExpenseBaseCents = 0;
        foreach ($expenses as $expense) {
            $converted = $convertToBase($expense->amount, $expense->account_id, $expense->currency ?? null);
            $convertedExpenses[] = [
                'expense' => $expense,
                'cents' => $converted,
                'date' => $expense->date instanceof Carbon ? $expense->date : Carbon::parse($expense->date),
            ];
            if ($converted !== null) {
                $totalExpenseBaseCents += $converted;
                $day = (int) ($expense->date instanceof Carbon ? $expense->date : Carbon::parse($expense->date))->format('d');
                $dailyCents[$day] = ($dailyCents[$day] ?? 0) + $converted;
            }
        }
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $dailySpending[] = [
                'day' => $d,
                'amount' => Money::fromCents($dailyCents[$d] ?? 0),
            ];
        }

        // Categories come from the verified snapshot (actual recorded expenses only).
        $expensesByCategory = array_map(fn ($row) => [
            'category' => $row['category'],
            'amount' => $row['amount'],
            'percentage' => $row['percentage'],
        ], $snapshot['categories']['current']);

        // Top expense spotlight.
        $topExpense = null;
        $topExpenseCents = -1;
        foreach ($convertedExpenses as $row) {
            $cents = $row['cents'] ?? Money::toCents($row['expense']->amount);
            if ($cents > $topExpenseCents) {
                $topExpenseCents = $cents;
                $expense = $row['expense'];
                $topExpense = [
                    'amount' => Money::fromCents($cents),
                    'category' => $expense->category ?? 'Uncategorized',
                    'description' => $expense->description,
                    'date' => $row['date']->format('m/d/Y'),
                ];
            }
        }

        $incomeCount = $incomes->count();
        $expenseCount = $expenses->count();
        $avgExpense = $expenseCount > 0 ? Money::fromCents((int) round($totalExpenseBaseCents / $expenseCount)) : 0.0;
        $daysNoSpending = collect($dailySpending)->filter(fn ($d) => $d['amount'] == 0 && $d['day'] <= min($selectedDate->day, $daysInMonth))->count();

        // Recent activity (merged timeline, last 8).
        $recentActivity = collect();
        foreach ($incomes->take(10) as $income) {
            $date = $income->date instanceof Carbon ? $income->date : Carbon::parse($income->date);
            $converted = $convertToBase($income->amount, $income->account_id, $income->currency ?? null);
            $recentActivity->push([
                'id' => $income->id,
                'type' => 'income',
                'amount' => Money::fromCents($converted ?? Money::toCents($income->amount)),
                'category' => $income->category,
                'description' => $income->description,
                'date' => $date->format('m/d/Y'),
                'timestamp' => $date->timestamp,
            ]);
        }
        foreach ($expenses->take(10) as $expense) {
            $date = $expense->date instanceof Carbon ? $expense->date : Carbon::parse($expense->date);
            $converted = $convertToBase($expense->amount, $expense->account_id, $expense->currency ?? null);
            $recentActivity->push([
                'id' => $expense->id,
                'type' => 'expense',
                'amount' => Money::fromCents($converted ?? Money::toCents($expense->amount)),
                'category' => $expense->category,
                'description' => $expense->description,
                'date' => $date->format('m/d/Y'),
                'timestamp' => $date->timestamp,
            ]);
        }
        $recentActivity = $recentActivity->sortByDesc('timestamp')->take(8)->values()->all();

        // Spending streak: consecutive months with positive recorded net.
        $earliestStart = $selectedDate->copy()->startOfMonth()->subMonthsNoOverflow(11);
        $streakIncomes = Income::where('user_id', $user->id)
            ->whereBetween('date', [$earliestStart->copy()->startOfDay(), $endOfMonth->copy()->endOfDay()])
            ->get(['amount', 'account_id', 'currency', 'date']);
        $streakExpenses = Expense::where('user_id', $user->id)
            ->whereBetween('date', [$earliestStart->copy()->startOfDay(), $endOfMonth->copy()->endOfDay()])
            ->get(['amount', 'account_id', 'currency', 'date']);
        $incomeByMonth = [];
        $expenseByMonth = [];
        foreach ($streakIncomes as $row) {
            $converted = $convertToBase($row->amount, $row->account_id, $row->currency ?? null);
            if ($converted === null) {
                continue;
            }
            $key = Carbon::parse($row->date)->format('Y-m');
            $incomeByMonth[$key] = ($incomeByMonth[$key] ?? 0) + $converted;
        }
        foreach ($streakExpenses as $row) {
            $converted = $convertToBase($row->amount, $row->account_id, $row->currency ?? null);
            if ($converted === null) {
                continue;
            }
            $key = Carbon::parse($row->date)->format('Y-m');
            $expenseByMonth[$key] = ($expenseByMonth[$key] ?? 0) + $converted;
        }
        $streakCount = 0;
        $checkDate = $selectedDate->copy();
        for ($i = 0; $i < 12; $i++) {
            $key = $checkDate->format('Y-m');
            $mIncome = $incomeByMonth[$key] ?? 0;
            $mExpense = $expenseByMonth[$key] ?? 0;
            if ($mIncome > $mExpense && ($mIncome > 0 || $mExpense > 0)) {
                $streakCount++;
            } else {
                break;
            }
            $checkDate = $checkDate->copy()->subMonth();
        }

        $budget = Budget::where('user_id', $user->id)->first();
        $financialGoals = FinancialGoal::where('user_id', $user->id)->orderBy('created_at', 'desc')->get();

        $upcomingBills = RecurringTransaction::where('user_id', $user->id)
            ->where('type', 'expense')
            ->where('is_active', true)
            ->orderBy('next_due_date', 'asc')
            ->get()
            ->map(function ($bill) use ($selectedDate, $convertToBase, $accountCurrencyMap) {
                $converted = $convertToBase($bill->amount, $bill->account_id);
                $currencyCode = $accountCurrencyMap[$bill->account_id] ?? null;

                return [
                    'id' => $bill->id,
                    'name' => $bill->name,
                    'amount' => Money::fromCents($converted ?? Money::toCents($bill->amount)),
                    'currency' => $currencyCode,
                    'frequency' => $bill->frequency,
                    'next_due_date' => $bill->next_due_date->toDateString(),
                    'days_until' => $selectedDate->diffInDays($bill->next_due_date, false),
                    'color' => $bill->color,
                ];
            });

        $recurringIncomes = RecurringTransaction::where('user_id', $user->id)
            ->where('type', 'income')
            ->where('is_active', true)
            ->get()
            ->map(function ($income) use ($convertToBase, $accountCurrencyMap) {
                $converted = $convertToBase($income->amount, $income->account_id);

                return [
                    'id' => $income->id,
                    'name' => $income->name,
                    'amount' => Money::fromCents($converted ?? Money::toCents($income->amount)),
                    'currency' => $accountCurrencyMap[$income->account_id] ?? null,
                    'frequency' => $income->frequency,
                    'next_due_date' => $income->next_due_date->toDateString(),
                    'color' => $income->color,
                ];
            });

        // Month flows per account (converted to the account currency).
        $monthIncomeGroups = Income::where('user_id', $user->id)
            ->whereNotNull('account_id')
            ->whereBetween('date', [$startOfMonth, $endOfMonth])
            ->selectRaw('account_id, currency, SUM(amount) as total')
            ->groupBy('account_id', 'currency')
            ->get();
        $monthExpenseGroups = Expense::where('user_id', $user->id)
            ->whereNotNull('account_id')
            ->whereBetween('date', [$startOfMonth, $endOfMonth])
            ->selectRaw('account_id, currency, SUM(amount) as total')
            ->groupBy('account_id', 'currency')
            ->get();
        $accountMonthIn = [];
        $accountMonthOut = [];
        foreach ($monthIncomeGroups as $group) {
            $accountCurrency = $accountCurrencyMap[$group->account_id] ?? $base;
            $txCurrency = strtoupper((string) ($group->currency ?: $accountCurrency));
            $converted = $this->currency->convertCents($user, Money::toCents($group->total), $txCurrency, $accountCurrency);
            if ($converted !== null) {
                $accountMonthIn[$group->account_id] = ($accountMonthIn[$group->account_id] ?? 0) + $converted;
            }
        }
        foreach ($monthExpenseGroups as $group) {
            $accountCurrency = $accountCurrencyMap[$group->account_id] ?? $base;
            $txCurrency = strtoupper((string) ($group->currency ?: $accountCurrency));
            $converted = $this->currency->convertCents($user, Money::toCents($group->total), $txCurrency, $accountCurrency);
            if ($converted !== null) {
                $accountMonthOut[$group->account_id] = ($accountMonthOut[$group->account_id] ?? 0) + $converted;
            }
        }

        $snapshotAccounts = collect($snapshot['balance']['accounts'])->keyBy('id');
        $accounts = Account::where('user_id', $user->id)
            ->where('is_archived', false)
            ->orderBy('created_at', 'asc')
            ->get()
            ->map(function ($account) use ($snapshotAccounts, $accountMonthIn, $accountMonthOut, $base) {
                $row = $snapshotAccounts[$account->id] ?? null;

                return [
                    'id' => $account->id,
                    'name' => $account->name,
                    'type' => $account->type,
                    'color' => $account->color,
                    'currency' => $row['currency'] ?? strtoupper($account->currency ?: $base),
                    'balance' => $row['balance'] ?? Money::fromCents(Money::toCents($account->initial_balance)),
                    'balance_base' => $row['balance_base'] ?? null,
                    'converted' => $row['converted'] ?? true,
                    'last4' => $account->last4,
                    'holder_name' => $account->holder_name,
                    'month_income' => Money::fromCents($accountMonthIn[$account->id] ?? 0),
                    'month_expense' => Money::fromCents($accountMonthOut[$account->id] ?? 0),
                ];
            });

        return Inertia::render('Dashboard', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_onboarded' => $user->is_onboarded,
            ],
            'currency' => [
                'code' => $base,
                'symbol' => $symbol,
                'decimals' => Money::decimals($base),
            ],
            'dashboard' => [
                'totalIncome' => $snapshot['month']['actual_income'],
                'totalExpense' => $snapshot['month']['actual_expense'],
                'netIncome' => $snapshot['month']['actual_net'],
                'projectedIncome' => $snapshot['month']['projected_income'],
                'projectedExpense' => $snapshot['month']['projected_expense'],
                'scheduledIncomeRemaining' => $snapshot['month']['scheduled_income_remaining'],
                'scheduledExpenseRemaining' => $snapshot['month']['scheduled_expense_remaining'],
                'netWorth' => $snapshot['net_worth'],
                'totalBalance' => $snapshot['balance']['total'],
                'prevMonthIncome' => $snapshot['previous_month']['actual_income'],
                'prevMonthExpense' => $snapshot['previous_month']['actual_expense'],
            ],
            'incomeEntries' => $incomes->map(function ($income) use ($convertToBase) {
                $converted = $convertToBase($income->amount, $income->account_id, $income->currency ?? null);
                $date = $income->date instanceof Carbon ? $income->date : Carbon::parse($income->date);

                return [
                    'id' => $income->id,
                    'amount' => Money::fromCents($converted ?? Money::toCents($income->amount)),
                    'currency' => $income->currency,
                    'date' => $date->format('m/d/Y'),
                    'category' => $income->category,
                    'description' => $income->description,
                ];
            }),
            'expenseEntries' => $expenses->map(function ($expense) use ($convertToBase) {
                $converted = $convertToBase($expense->amount, $expense->account_id, $expense->currency ?? null);
                $date = $expense->date instanceof Carbon ? $expense->date : Carbon::parse($expense->date);

                return [
                    'id' => $expense->id,
                    'amount' => Money::fromCents($converted ?? Money::toCents($expense->amount)),
                    'currency' => $expense->currency,
                    'date' => $date->format('m/d/Y'),
                    'category' => $expense->category,
                    'description' => $expense->description,
                ];
            }),
            'dailySpending' => $dailySpending,
            'expensesByCategory' => $expensesByCategory,
            'topExpense' => $topExpense,
            'transactionStats' => [
                'total' => $incomeCount + $expenseCount,
                'incomeCount' => $incomeCount,
                'expenseCount' => $expenseCount,
                'avgExpense' => $avgExpense,
                'daysNoSpending' => $daysNoSpending,
            ],
            'recentActivity' => $recentActivity,
            'savingsStreak' => $streakCount,
            'ytd' => [
                'income' => $snapshot['ytd']['income'],
                'expense' => $snapshot['ytd']['expense'],
                'net' => $snapshot['ytd']['net'],
                'dayOfYear' => $selectedDate->dayOfYear,
                'daysInYear' => $selectedDate->isLeapYear() ? 366 : 365,
            ],
            'budget' => $budget ? ['monthly_limit' => (float) $budget->monthly_limit] : null,
            'financialGoals' => $financialGoals->map(fn ($goal) => [
                'id' => $goal->id,
                'name' => $goal->name,
                'target_amount' => (float) $goal->target_amount,
                'current_amount' => (float) $goal->current_amount,
                'deadline' => $goal->deadline?->format('Y-m-d'),
                'color' => $goal->color,
            ]),
            'recurringIncomes' => $recurringIncomes->values(),
            'upcomingBills' => $upcomingBills->values(),
            'recurringTransactions' => RecurringTransaction::where('user_id', $user->id)
                ->where('is_active', true)
                ->orderBy('next_due_date', 'asc')
                ->get()
                ->map(function ($rt) use ($convertToBase, $accountCurrencyMap) {
                    $converted = $convertToBase($rt->amount, $rt->account_id);

                    return [
                        'id' => $rt->id,
                        'name' => $rt->name,
                        'amount' => Money::fromCents($converted ?? Money::toCents($rt->amount)),
                        'currency' => $accountCurrencyMap[$rt->account_id] ?? null,
                        'type' => $rt->type,
                        'frequency' => $rt->frequency,
                        'next_due_date' => $rt->next_due_date->toDateString(),
                        'color' => $rt->color,
                    ];
                }),
            'accounts' => $accounts->values(),
            'intelligence' => [
                'insights' => $insights,
                'forecast' => Arr::only($forecast, [
                    'days',
                    'projected_balance',
                    'expected_income',
                    'expected_expenses',
                    'fixed_expenses',
                    'variable_expenses',
                    'lowest_balance',
                    'lowest_balance_date',
                    'negative_balance_dates',
                    'shortfall_dates',
                    'risk',
                    'confidence',
                    'confidence_label',
                    'has_sufficient_data',
                    'uses_payday_schedules',
                ]),
                'payday' => $payday,
                'recommendations' => $overview['recommendations'],
                'dataQuality' => $snapshot['data_quality'],
                'aiEnabled' => $this->aiConfig->isConfigured($user),
            ],
        ]);
    }
}
