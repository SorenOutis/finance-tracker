<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            if (! Schema::hasColumn('expenses', 'recurring_transaction_id')) {
                $table->foreignId('recurring_transaction_id')
                    ->nullable()
                    ->after('account_id')
                    ->constrained('recurring_transactions')
                    ->nullOnDelete();
            }
        });

        Schema::table('incomes', function (Blueprint $table) {
            if (! Schema::hasColumn('incomes', 'recurring_transaction_id')) {
                $table->foreignId('recurring_transaction_id')
                    ->nullable()
                    ->after('account_id')
                    ->constrained('recurring_transactions')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            if (Schema::hasColumn('expenses', 'recurring_transaction_id')) {
                $table->dropConstrainedForeignId('recurring_transaction_id');
            }
        });

        Schema::table('incomes', function (Blueprint $table) {
            if (Schema::hasColumn('incomes', 'recurring_transaction_id')) {
                $table->dropConstrainedForeignId('recurring_transaction_id');
            }
        });
    }
};
