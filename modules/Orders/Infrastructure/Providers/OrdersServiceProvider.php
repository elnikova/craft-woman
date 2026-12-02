<?php

namespace Modules\Orders\Infrastructure\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Orders\Application\Contracts\PurchaseHistory;
use Modules\Orders\Application\Services\CartService;
use Modules\Orders\Application\Services\CheckoutService;
use Modules\Orders\Application\Services\OrderService;
use Modules\Orders\Infrastructure\Persistence\EloquentPurchaseHistory;
use Modules\Orders\Infrastructure\Persistence\OrderGroup;
use Modules\Orders\Infrastructure\Persistence\OrderItem;
use Modules\Orders\Presentation\Console\ExpireUnpaidOrdersCommand;
use Modules\Orders\Presentation\Console\RemindUnpaidOrdersCommand;

class OrdersServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CartService::class);
        $this->app->singleton(CheckoutService::class);
        $this->app->singleton(OrderService::class);
        $this->app->singleton(PurchaseHistory::class, EloquentPurchaseHistory::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Persistence/Migrations');

        if ($this->app->runningInConsole()) {
            $this->commands([ExpireUnpaidOrdersCommand::class, RemindUnpaidOrdersCommand::class]);
        }

        // Needs a running scheduler: `php artisan schedule:work` (the `scheduler` container in Docker)
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('orders:expire-unpaid')->everyFiveMinutes()->withoutOverlapping();
            $schedule->command('orders:remind-unpaid')->everyFiveMinutes()->withoutOverlapping();
        });

        Route::model('group', OrderGroup::class);
        Route::model('item', OrderItem::class);

        Route::middleware('api')
            ->prefix('api/v1')
            ->group(__DIR__.'/../../Presentation/Http/Routes/api.php');
    }
}
