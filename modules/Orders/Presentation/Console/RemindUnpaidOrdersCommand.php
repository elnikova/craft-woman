<?php

namespace Modules\Orders\Presentation\Console;

use Illuminate\Console\Command;
use Modules\Orders\Application\Services\OrderService;

/** Runs every five minutes from the scheduler (OrdersServiceProvider). */
class RemindUnpaidOrdersCommand extends Command
{
    protected $signature = 'orders:remind-unpaid';

    protected $description = 'Remind customers whose unpaid online orders are about to be cancelled';

    public function handle(OrderService $orders): int
    {
        $count = $orders->remindDue();
        $this->info("Sent {$count} payment reminder(s).");

        return self::SUCCESS;
    }
}
