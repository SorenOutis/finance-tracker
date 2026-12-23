<?php

namespace App\Http\Controllers;

use App\Models\PaydaySchedule;
use App\Services\Finance\LocalClock;
use App\Services\Finance\PaydayCalendar;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PaydayScheduleController extends Controller
{
    public function store(Request $request)
    {
        $userId = auth()->id();
        $validated = $this->validateSchedule($request, $userId);
        $validated = $this->normalizeSchedule($validated);

        PaydaySchedule::create([
            'user_id' => $userId,
            ...$validated,
        ]);

        return back();
    }

    public function update(Request $request, PaydaySchedule $payday_schedule)
    {
        if ($payday_schedule->user_id !== auth()->id()) {
            abort(403);
        }

        $validated = $this->validateSchedule($request, auth()->id());
        $validated = $this->normalizeSchedule($validated);

        $payday_schedule->update($validated);

        return back();
    }

    public function destroy(PaydaySchedule $payday_schedule)
    {
        if ($payday_schedule->user_id !== auth()->id()) {
            abort(403);
        }

        $payday_schedule->delete();

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function validateSchedule(Request $request, int $userId): array
    {
        $request->merge([
            'next_pay_date' => $request->filled('next_pay_date') ? $request->input('next_pay_date') : null,
            'day_of_month' => $request->filled('day_of_month') ? $request->input('day_of_month') : null,
            'second_day_of_month' => $request->filled('second_day_of_month') ? $request->input('second_day_of_month') : null,
            'account_id' => $request->filled('account_id') ? $request->input('account_id') : null,
        ]);

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:1000000000'],
            'frequency' => ['required', 'in:monthly,semi_monthly,biweekly,weekly,irregular'],
            'next_pay_date' => ['nullable', 'date', 'required_if:frequency,weekly,biweekly,irregular'],
            'day_of_month' => ['nullable', 'integer', 'min:1', 'max:31'],
            'second_day_of_month' => ['nullable', 'integer', 'min:1', 'max:31'],
            'account_id' => [
                'nullable',
                Rule::exists('accounts', 'id')->where(fn ($query) => $query->where('user_id', $userId)),
            ],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function normalizeSchedule(array $validated): array
    {
        $frequency = $validated['frequency'];
        $today = LocalClock::today();

        if ($frequency === 'monthly') {
            $day = (int) ($validated['day_of_month'] ?? 0);
            if ($day < 1) {
                $day = $validated['next_pay_date']
                    ? Carbon::parse($validated['next_pay_date'])->day
                    : $today->day;
                $day = min(31, max(1, $day));
            }
            $validated['day_of_month'] = $day;
            $validated['second_day_of_month'] = null;
        }

        if ($frequency === 'semi_monthly') {
            $first = (int) ($validated['day_of_month'] ?? 0);
            $second = (int) ($validated['second_day_of_month'] ?? 0);
            if ($first < 1) {
                $first = $validated['next_pay_date']
                    ? Carbon::parse($validated['next_pay_date'])->day
                    : 15;
            }
            if ($second < 1) {
                $second = $first + 15 > 31 ? $first + 15 - 31 : $first + 15;
            }
            $validated['day_of_month'] = min(31, max(1, $first));
            $validated['second_day_of_month'] = min(31, max(1, $second));
        }

        if (in_array($frequency, ['monthly', 'semi_monthly'], true)) {
            $schedule = new PaydaySchedule([
                'frequency' => $frequency,
                'next_pay_date' => $validated['next_pay_date'] ?? null,
                'day_of_month' => $validated['day_of_month'] ?? null,
                'second_day_of_month' => $validated['second_day_of_month'] ?? null,
            ]);
            $next = PaydayCalendar::nextDate($schedule, $today);
            $validated['next_pay_date'] = $next?->toDateString() ?? $today->toDateString();
        } else {
            $validated['day_of_month'] = null;
            $validated['second_day_of_month'] = null;
        }

        $validated['is_active'] = (bool) ($validated['is_active'] ?? true);

        return $validated;
    }
}
