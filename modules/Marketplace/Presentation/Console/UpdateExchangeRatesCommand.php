<?php

namespace Modules\Marketplace\Presentation\Console;

use Illuminate\Console\Command;
use Modules\Marketplace\Application\Services\ExchangeRateService;
use Throwable;

/** Runs from the scheduler (MarketplaceServiceProvider); safe to run by hand. */
class UpdateExchangeRatesCommand extends Command
{
    protected $signature = 'rates:update';

    protected $description = 'Download official exchange rates from the National Bank of Ukraine for approximate prices';

    public function handle(ExchangeRateService $rates): int
    {
        try {
            foreach ($rates->update() as $currency => $rate) {
                $this->line("{$currency}: {$rate} UAH");
            }
        } catch (Throwable $e) {
            // Old rates keep working; the next run tries again
            report($e);
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
