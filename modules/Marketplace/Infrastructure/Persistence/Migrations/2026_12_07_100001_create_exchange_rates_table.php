<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Official rates for showing approximate prices in the visitor's currency.
 * Payments always use the listing's own currency; these rates never touch money that is charged.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->char('currency', 3)->primary();
            // Hryvnias for one unit of the currency, as the National Bank of Ukraine publishes it
            $table->decimal('uah_per_unit', 14, 6);
            $table->date('rate_date')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exchange_rates');
    }
};
