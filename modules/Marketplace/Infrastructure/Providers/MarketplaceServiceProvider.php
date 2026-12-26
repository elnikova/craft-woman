<?php

namespace Modules\Marketplace\Infrastructure\Providers;

use App\Contracts\ExchangeRates;
use App\Events\RatingChanged;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Identity\Application\Contracts\MakerWorkIndex;
use Modules\Marketplace\Application\Contracts\ProductCatalog;
use Modules\Marketplace\Application\Listeners\StoreProductRating;
use Modules\Marketplace\Application\Services\CategoryService;
use Modules\Marketplace\Application\Services\ExchangeRateService;
use Modules\Marketplace\Application\Services\InventoryService;
use Modules\Marketplace\Application\Services\ProductMediaService;
use Modules\Marketplace\Application\Services\ProductService;
use Modules\Marketplace\Infrastructure\Persistence\EloquentMakerWorkIndex;
use Modules\Marketplace\Infrastructure\Persistence\EloquentProductCatalog;
use Modules\Marketplace\Infrastructure\Persistence\Product;
use Modules\Marketplace\Policies\CatalogAdminPolicy;
use Modules\Marketplace\Policies\ProductPolicy;
use Modules\Marketplace\Presentation\Console\UpdateExchangeRatesCommand;

class MarketplaceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CategoryService::class);
        $this->app->singleton(ProductService::class);
        $this->app->singleton(ProductMediaService::class);
        $this->app->singleton(InventoryService::class);
        $this->app->singleton(ExchangeRateService::class);
        // Every catalog's price filter converts with these rates (App\Support\PriceFilter)
        $this->app->singleton(ExchangeRates::class, fn ($app) => $app->make(ExchangeRateService::class));
        $this->app->singleton(ProductCatalog::class, EloquentProductCatalog::class);
        // Implements an Identity contract: the Maker directory searches by what Makers make
        $this->app->singleton(MakerWorkIndex::class, EloquentMakerWorkIndex::class);
    }

    public function boot(): void
    {
        Event::listen(RatingChanged::class, StoreProductRating::class);
        $this->loadMigrationsFrom(__DIR__.'/../Persistence/Migrations');

        if ($this->app->runningInConsole()) {
            $this->commands([UpdateExchangeRatesCommand::class]);
        }

        // The bank publishes the next day's rates in the afternoon (Kyiv time); two runs catch it and retry a failure
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('rates:update')->twiceDaily(8, 17)->timezone('Europe/Kyiv')->withoutOverlapping();
        });

        Gate::define('manage-catalog', [CatalogAdminPolicy::class, 'manage']);
        Gate::policy(Product::class, ProductPolicy::class);

        Route::middleware('api')
            ->prefix('api/v1')
            ->group(__DIR__.'/../../Presentation/Http/Routes/api.php');
    }
}
