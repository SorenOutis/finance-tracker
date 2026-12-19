<?php

namespace App\Http\Controllers;

use App\Models\Income;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class IncomeController extends Controller
{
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
        ]);

        Income::create([
            'user_id' => $userId,
            'account_id' => $validated['account_id'] ?? null,
            'amount' => $validated['amount'],
            'date' => $validated['date'],
            'category' => $validated['category'] ?? null,
            'description' => $validated['description'] ?? null,
        ]);

        return redirect()->back();
    }

    public function index()
    {
        return Income::where('user_id', auth()->id())->get();
    }

    public function destroy(Income $income)
    {
        if ($income->user_id !== auth()->id()) {
            abort(403);
        }

        $income->delete();

        return redirect()->back();
    }
}
