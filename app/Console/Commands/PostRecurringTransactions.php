<?php

namespace App\Console\Commands;

use App\Models\Account;
use App\Models\Expense;
use App\Models\Income;
use App\Models\RecurringTransaction;
use App\Models\User;
use App\Services\Finance\RecurringSchedule;
use Carbon\Carbon;
use Illuminate\Console\Command;

class PostRecurringTransactions extends Command
{
    protected $signature = 'finance:post-recurring';

    protected $description = 'Auto-create income/expense records for due recurring transactions and advance their due dates';

    public function handle(): int
    {
        $today = Carbon::today();

        $dueTransactions = RecurringTransaction::where('is_active', true)
            ->where('next_due_date', '<=', $today)
            ->get();

        if ($dueTransactions->isEmpty()) {
            $this->info('No recurring transactions due today.');

            return Command::SUCCESS;
        }

        $posted = 0;

        foreach ($dueTransactions as $tx) {
            $account = $tx->account_id
                ? Account::where('user_id', $tx->user_id)->where('id', $tx->account_id)->first()
                : Account::where('user_id', $tx->user_id)->where('is_archived', false)->orderBy('id')->first();
            $accountId = $account?->id;
            $currency = $account?->currency ?: User::where('id', $tx->user_id)->value('base_currency') ?: 'PHP';

            if ($tx->type === 'income') {
                Income::create([
                    'user_id' => $tx->user_id,
                    'account_id' => $accountId,
                    'recurring_transaction_id' => $tx->id,
                    'amount' => $tx->amount,
                    'currency' => strtoupper($currency),
                    'date' => $today,
                    'category' => $tx->category,
                    'description' => 'Auto: '.($tx->name ?? $tx->category ?? 'Recurring Income'),
                ]);
            } elseif ($tx->type === 'expense') {
                Expense::create([
                    'user_id' => $tx->user_id,
                    'account_id' => $accountId,
                    'recurring_transaction_id' => $tx->id,
                    'amount' => $tx->amount,
                    'currency' => strtoupper($currency),
                    'date' => $today,
                    'category' => $tx->category,
                    'description' => 'Auto: '.($tx->name ?? $tx->category ?? 'Recurring Expense'),
                ]);
            }

            // Advance the next due date using the shared schedule helper so
            // month-end dates never overflow (Jan 31 + 1 month = Feb 28).
            $tx->update([
                'next_due_date' => RecurringSchedule::advance(
                    $tx->next_due_date,
                    $tx->frequency,
                ),
            ]);
            $posted++;
        }

        $this->info("Posted {$posted} recurring transaction(s).");

        return Command::SUCCESS;
    }
}
