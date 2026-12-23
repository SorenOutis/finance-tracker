<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('incomes', function (Blueprint $table) {
            if (! Schema::hasColumn('incomes', 'currency')) {
                $table->string('currency', 8)->nullable()->after('amount');
            }
        });

        Schema::table('expenses', function (Blueprint $table) {
            if (! Schema::hasColumn('expenses', 'currency')) {
                $table->string('currency', 8)->nullable()->after('amount');
            }
        });

        foreach (['incomes', 'expenses'] as $tableName) {
            DB::table($tableName)->orderBy('id')->chunkById(500, function ($rows) use ($tableName): void {
                foreach ($rows as $row) {
                    if ($row->currency !== null) {
                        continue;
                    }

                    $currency = null;
                    if ($row->account_id) {
                        $currency = DB::table('accounts')->where('id', $row->account_id)->value('currency');
                    }
                    if (! $currency) {
                        $currency = DB::table('users')->where('id', $row->user_id)->value('base_currency');
                    }

                    DB::table($tableName)->where('id', $row->id)->update([
                        'currency' => strtoupper($currency ?: 'PHP'),
                    ]);
                }
            });
        }
    }

    public function down(): void
    {
        Schema::table('incomes', function (Blueprint $table) {
            if (Schema::hasColumn('incomes', 'currency')) {
                $table->dropColumn('currency');
            }
        });

        Schema::table('expenses', function (Blueprint $table) {
            if (Schema::hasColumn('expenses', 'currency')) {
                $table->dropColumn('currency');
            }
        });
    }
};
