<?php

namespace Modules\Orders\Presentation\Console;

use Illuminate\Console\Command;
use Modules\Orders\Application\Services\OrderService;

/** Runs every five minutes from the scheduler (OrdersServiceProvider). */
class ExpireUnpaidOrdersCommand extends Command
{
    protected $signature = 'orders:expire-unpaid';

    protected $description = 'Cancel online orders that were not paid in time and release their stock and seats';

    public function handle(OrderService $orders): int
    {
        $count = $orders->expireOverdue();
        $this->info("Cancelled {$count} unpaid order(s).");

        return self::SUCCESS;
    }
}
