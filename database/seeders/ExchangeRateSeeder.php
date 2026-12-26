<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Marketplace\Application\Services\ExchangeRateService;
use Throwable;

/**
 * Real NBU rates when the bank is reachable; otherwise rough ones, so approximate prices work offline.
 * Rough rates have no date, and `php artisan rates:update` replaces them.
 */
class ExchangeRateSeeder extends Seeder
{
    public function run(ExchangeRateService $rates): void
    {
        // NBU_FETCH_ON_SEED=false skips the bank (offline work, CI): no waiting for network timeouts
        if (config('services.nbu.fetch_on_seed')) {
            try {
                $rates->update();

                return;
            } catch (Throwable) {
                $this->command->warn('NBU rates unavailable, seeding approximate ones. Run `php artisan rates:update` later.');
            }
        }

        foreach (['USD' => 41.5, 'EUR' => 48.5] as $currency => $rate) {
            DB::table('exchange_rates')->updateOrInsert(['currency' => $currency], ['uah_per_unit' => $rate, 'rate_date' => null, 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}
