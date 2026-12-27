<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_subscriptions', function (Blueprint $table) {
            $table->string('stripe_customer_id')->nullable()->after('payment_provider_reference');
            $table->string('stripe_subscription_id')->nullable()->after('stripe_customer_id');
            $table->string('stripe_checkout_session_id')->nullable()->after('stripe_subscription_id');
        });

        Schema::table('user_subscriptions', function (Blueprint $table) {
            $table->unique('stripe_subscription_id');
            $table->index('stripe_customer_id');
            $table->index('stripe_checkout_session_id');
        });
    }

    public function down(): void
    {
        Schema::table('user_subscriptions', function (Blueprint $table) {
            $table->dropUnique(['stripe_subscription_id']);
            $table->dropIndex(['stripe_customer_id']);
            $table->dropIndex(['stripe_checkout_session_id']);
        });

        Schema::table('user_subscriptions', function (Blueprint $table) {
            $table->dropColumn([
                'stripe_customer_id',
                'stripe_subscription_id',
                'stripe_checkout_session_id',
            ]);
        });
    }
};
