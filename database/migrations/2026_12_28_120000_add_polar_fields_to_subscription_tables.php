<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->string('polar_product_id')->nullable()->unique();
        });

        Schema::table('user_subscriptions', function (Blueprint $table) {
            $table->string('polar_subscription_id')->nullable()->unique();
            $table->string('polar_checkout_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('user_subscriptions', function (Blueprint $table) {
            $table->dropUnique(['polar_subscription_id']);
            $table->dropIndex(['polar_checkout_id']);
            $table->dropColumn(['polar_subscription_id', 'polar_checkout_id']);
        });

        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->dropUnique(['polar_product_id']);
            $table->dropColumn('polar_product_id');
        });
    }
};
