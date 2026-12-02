<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Online orders must be paid within a time window (config orders.payment_timeout_hours).
 * payment_due_at is fixed at checkout, so changing the setting doesn't move existing deadlines;
 * expired_at marks orders cancelled because the window passed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('payment_due_at')->nullable()->after('placed_at');
            $table->timestamp('expired_at')->nullable()->after('paid_at');
            $table->index(['status', 'payment_due_at']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['status', 'payment_due_at']);
            $table->dropColumn(['payment_due_at', 'expired_at']);
        });
    }
};
