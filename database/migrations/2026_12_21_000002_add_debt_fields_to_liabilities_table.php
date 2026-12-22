<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('liabilities', function (Blueprint $table) {
            $table->decimal('interest_rate', 5, 2)->nullable()->after('type');
            $table->decimal('minimum_payment', 12, 2)->nullable()->after('interest_rate');
        });
    }

    public function down(): void
    {
        Schema::table('liabilities', function (Blueprint $table) {
            $table->dropColumn(['interest_rate', 'minimum_payment']);
        });
    }
};
