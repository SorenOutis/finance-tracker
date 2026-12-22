<?php

namespace App\Services\Finance;

use App\Models\Liability;
use App\Models\User;

/**
 * Compares snowball (smallest balance first) and avalanche (highest rate first)
 * debt repayment strategies using recorded liabilities.
 */
class DebtService
{
    /**
     * @return array<string, mixed>
     */
    public function compare(User $user, int $extraMonthlyPaymentCents = 0): array
    {
        $liabilities = Liability::where('user_id', $user->id)
            ->where('amount', '>', 0)
            ->get()
            ->map(function ($liability) {
                $balanceCents = Money::toCents($liability->amount);
                $rate = (float) ($liability->interest_rate ?? 0);
                $minimumCents = Money::toCents($liability->minimum_payment);
                if ($minimumCents <= 0) {
                    $minimumCents = max(100, (int) round($balanceCents * 0.05));
                }

                return [
                    'id' => $liability->id,
                    'name' => $liability->name,
                    'balance_cents' => $balanceCents,
                    'rate' => $rate,
                    'minimum_cents' => $minimumCents,
                ];
            })
            ->values()
            ->all();

        if ($liabilities === []) {
            return [
                'has_debts' => false,
                'debts' => [],
                'snowball' => null,
                'avalanche' => null,
                'recommendation' => null,
            ];
        }

        $snowball = $this->simulate($liabilities, $extraMonthlyPaymentCents, 'snowball');
        $avalanche = $this->simulate($liabilities, $extraMonthlyPaymentCents, 'avalanche');

        $recommendation = $avalanche['total_interest_cents'] < $snowball['total_interest_cents']
            ? 'avalanche'
            : ($snowball['total_interest_cents'] < $avalanche['total_interest_cents'] ? 'snowball' : 'equal');

        return [
            'has_debts' => true,
            'debts' => array_map(fn ($debt) => [
                'id' => $debt['id'],
                'name' => $debt['name'],
                'balance' => Money::fromCents($debt['balance_cents']),
                'interest_rate' => $debt['rate'],
                'minimum_payment' => Money::fromCents($debt['minimum_cents']),
            ], $liabilities),
            'snowball' => $this->present($snowball),
            'avalanche' => $this->present($avalanche),
            'recommendation' => $recommendation,
            'estimated_interest_saved' => Money::fromCents(max(0, $snowball['total_interest_cents'] - $avalanche['total_interest_cents'])),
        ];
    }

    /**
     * @param  array<int, array{id:int,name:string,balance_cents:int,rate:float,minimum_cents:int}>  $debts
     * @return array{months:int,total_interest_cents:int,order:array<int,string>,total_paid_cents:int}
     */
    private function simulate(array $debts, int $extraMonthlyPaymentCents, string $strategy): array
    {
        $working = $debts;
        $totalInterest = 0;
        $totalPaid = 0;
        $months = 0;
        $order = [];

        while ($months < 600) {
            $active = array_values(array_filter($working, fn ($debt) => $debt['balance_cents'] > 0));
            if ($active === []) {
                break;
            }

            usort($active, function ($a, $b) use ($strategy) {
                if ($strategy === 'avalanche') {
                    return $b['rate'] <=> $a['rate'] ?: $a['balance_cents'] <=> $b['balance_cents'];
                }

                return $a['balance_cents'] <=> $b['balance_cents'] ?: $b['rate'] <=> $a['rate'];
            });

            $months++;
            $budget = $extraMonthlyPaymentCents;

            foreach ($active as $debt) {
                $budget += $debt['minimum_cents'];
            }

            foreach ($active as $debt) {
                $index = array_search($debt['id'], array_column($working, 'id'), true);
                if ($index === false) {
                    continue;
                }

                $monthlyRate = $working[$index]['rate'] / 100 / 12;
                $interest = (int) round($working[$index]['balance_cents'] * $monthlyRate);
                $working[$index]['balance_cents'] += $interest;
                $totalInterest += $interest;

                if (! in_array($debt['name'], $order, true)) {
                    $order[] = $debt['name'];
                }

                $payment = min($budget, max($working[$index]['minimum_cents'], 0) + $extraMonthlyPaymentCents);
                $payment = min($payment, $working[$index]['balance_cents']);
                if ($payment <= 0) {
                    continue;
                }

                $working[$index]['balance_cents'] -= $payment;
                $budget -= $payment;
                $totalPaid += $payment;
                if ($budget <= 0) {
                    $budget = 0;
                }
            }

            // Apply any remaining budget to the focus debt.
            if ($budget > 0) {
                $focus = $active[0];
                $index = array_search($focus['id'], array_column($working, 'id'), true);
                if ($index !== false) {
                    $payment = min($budget, $working[$index]['balance_cents']);
                    $working[$index]['balance_cents'] -= $payment;
                    $totalPaid += $payment;
                }
            }
        }

        return [
            'months' => $months,
            'total_interest_cents' => $totalInterest,
            'order' => $order,
            'total_paid_cents' => $totalPaid,
        ];
    }

    /**
     * @param  array{months:int,total_interest_cents:int,order:array<int,string>,total_paid_cents:int}  $result
     * @return array<string, mixed>
     */
    private function present(array $result): array
    {
        $years = intdiv($result['months'], 12);
        $remainingMonths = $result['months'] % 12;

        return [
            'months' => $result['months'],
            'duration_label' => trim(($years > 0 ? $years.'y ' : '').$remainingMonths.'m') ?: '0m',
            'total_interest' => Money::fromCents($result['total_interest_cents']),
            'total_paid' => Money::fromCents($result['total_paid_cents']),
            'order' => $result['order'],
        ];
    }
}
