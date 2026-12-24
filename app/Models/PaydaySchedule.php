<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaydaySchedule extends Model
{
    protected $fillable = [
        'user_id',
        'account_id',
        'name',
        'amount',
        'frequency',
        'next_pay_date',
        'day_of_month',
        'second_day_of_month',
        'is_active',
        'notes',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'next_pay_date' => 'date',
        'is_active' => 'boolean',
        'day_of_month' => 'integer',
        'second_day_of_month' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
