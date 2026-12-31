<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Expense extends Model
{
    protected $fillable = ['user_id', 'account_id', 'recurring_transaction_id', 'amount', 'currency', 'date', 'category', 'description', 'receipt_photo_path'];

    protected $casts = [
        'date' => 'datetime',
        'amount' => 'decimal:2',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function recurringTransaction()
    {
        return $this->belongsTo(RecurringTransaction::class);
    }

    /**
     * Get the full URL to the receipt photo, or null if none exists.
     */
    public function getReceiptUrlAttribute(): ?string
    {
        if (! $this->receipt_photo_path) {
            return null;
        }

        return route('expenses.receipt.show', $this);
    }

    /**
     * Delete the receipt photo when the expense is deleted.
     */
    protected static function booted(): void
    {
        static::deleting(function (Expense $expense) {
            if ($expense->receipt_photo_path) {
                Storage::disk('local')->delete($expense->receipt_photo_path);
                Storage::disk('public')->delete($expense->receipt_photo_path);
            }
        });
    }
}
