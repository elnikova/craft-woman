<?php

namespace Modules\Workshops\Presentation\Console;

use Illuminate\Console\Command;
use Modules\Workshops\Application\Services\WorkshopService;

/** Runs every fifteen minutes from the scheduler (WorkshopsServiceProvider). */
class SendWorkshopRemindersCommand extends Command
{
    protected $signature = 'workshops:send-reminders';

    protected $description = 'Remind participants about workshop sessions that start within a day';

    public function handle(WorkshopService $workshops): int
    {
        $count = $workshops->sendReminders();
        $this->info("Sent reminders for {$count} session(s).");

        return self::SUCCESS;
    }
}
