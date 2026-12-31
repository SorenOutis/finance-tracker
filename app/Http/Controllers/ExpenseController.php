<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Expense;
use App\Models\User;
use App\Services\Finance\CurrencyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ExpenseController extends Controller
{
    public function page(Request $request)
    {
        $user = $request->user();

        $accountMap = Account::where('user_id', $user->id)
            ->get(['id', 'name', 'color', 'type'])
            ->keyBy('id');

        $expenses = Expense::where('user_id', $user->id)
            ->orderBy('date', 'desc')
            ->orderBy('id', 'desc')
            ->get()
            ->map(fn ($e) => [
                'id' => $e->id,
                'amount' => (float) $e->amount,
                'date' => $e->date->toDateString(),
                'category' => $e->category,
                'description' => $e->description,
                'receipt_url' => $e->receipt_url,
                'account' => $accountMap[$e->account_id] ?? null,
            ]);

        $accounts = $accountMap
            ->values()
            ->map(fn ($a) => ['id' => $a->id, 'name' => $a->name, 'type' => $a->type]);

        return Inertia::render('Expenses', [
            'expenses' => $expenses,
            'accounts' => $accounts,
        ]);
    }

    public function store(Request $request)
    {
        $userId = auth()->id();

        $validated = $request->validate([
            'amount' => 'required|numeric|gt:0',
            'date' => 'required|date',
            'category' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:1000',
            'account_id' => [
                'nullable',
                Rule::exists('accounts', 'id')->where(fn ($query) => $query->where('user_id', $userId)),
            ],
            'receipt_photo' => 'nullable|image|max:10240',
        ]);

        $accountId = $validated['account_id'] ?? null;
        $currency = $this->resolveTransactionCurrency($request->user(), $accountId);

        $expense = Expense::create([
            'user_id' => $userId,
            'account_id' => $accountId,
            'amount' => $validated['amount'],
            'currency' => $currency,
            'date' => $validated['date'],
            'category' => $validated['category'] ?? null,
            'description' => $validated['description'] ?? null,
        ]);

        // Handle receipt photo upload
        if ($request->hasFile('receipt_photo')) {
            $path = $request->file('receipt_photo')->store('receipts/'.$expense->id, 'local');
            $expense->update(['receipt_photo_path' => $path]);
        }

        return redirect()->back();
    }

    public function showReceipt(Request $request, Expense $expense)
    {
        if ($expense->user_id !== $request->user()->id) {
            abort(403);
        }

        if (! $expense->receipt_photo_path) {
            abort(404);
        }

        $disk = match (true) {
            Storage::disk('local')->exists($expense->receipt_photo_path) => 'local',
            Storage::disk('public')->exists($expense->receipt_photo_path) => 'public',
            default => null,
        };

        if ($disk === null) {
            abort(404);
        }

        return Storage::disk($disk)->response($expense->receipt_photo_path, null, [
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function uploadReceipt(Request $request, Expense $expense)
    {
        if ($expense->user_id !== auth()->id()) {
            abort(403);
        }

        $request->validate([
            'receipt_photo' => 'required|image|max:10240', // max 10MB
        ]);

        // Delete old receipt if exists
        if ($expense->receipt_photo_path) {
            Storage::disk('local')->delete($expense->receipt_photo_path);
            Storage::disk('public')->delete($expense->receipt_photo_path);
        }

        $path = $request->file('receipt_photo')->store('receipts/'.$expense->id, 'local');
        $expense->update(['receipt_photo_path' => $path]);

        return response()->json([
            'receipt_url' => $expense->receipt_url,
        ]);
    }

    public function deleteReceipt(Expense $expense)
    {
        if ($expense->user_id !== auth()->id()) {
            abort(403);
        }

        if ($expense->receipt_photo_path) {
            Storage::disk('local')->delete($expense->receipt_photo_path);
            Storage::disk('public')->delete($expense->receipt_photo_path);
            $expense->update(['receipt_photo_path' => null]);
        }

        return response()->json(['success' => true]);
    }

    private function resolveTransactionCurrency(User $user, ?int $accountId): string
    {
        $currencyService = app(CurrencyService::class);
        if ($accountId) {
            $account = Account::where('user_id', $user->id)->find($accountId);
            if ($account && $account->currency) {
                return strtoupper($account->currency);
            }
        }

        return $currencyService->baseCurrency($user);
    }

    public function destroy(Expense $expense)
    {
        if ($expense->user_id !== auth()->id()) {
            abort(403);
        }

        $expense->delete();

        return redirect()->back();
    }
}
