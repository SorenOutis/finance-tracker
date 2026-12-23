<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'base_currency')) {
                $table->string('base_currency', 8)->default('PHP')->after('email');
            }
            if (! Schema::hasColumn('users', 'minimum_cash_buffer')) {
                $table->decimal('minimum_cash_buffer', 14, 2)->default(0)->after('base_currency');
            }
        });

        // Keep existing users aligned with their first wallet currency.
        DB::table('users')->orderBy('id')->chunkById(100, function ($users): void {
            foreach ($users as $user) {
                $currency = DB::table('accounts')
                    ->where('user_id', $user->id)
                    ->orderBy('id')
                    ->value('currency');

                if ($currency) {
                    DB::table('users')->where('id', $user->id)->update([
                        'base_currency' => strtoupper($currency),
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'minimum_cash_buffer')) {
                $table->dropColumn('minimum_cash_buffer');
            }
            if (Schema::hasColumn('users', 'base_currency')) {
                $table->dropColumn('base_currency');
            }
        });
    }
};
