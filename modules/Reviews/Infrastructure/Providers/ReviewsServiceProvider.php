<?php

namespace Modules\Reviews\Infrastructure\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Reviews\Application\Contracts\ReviewTargets;
use Modules\Reviews\Application\Services\ReviewService;
use Modules\Reviews\Infrastructure\Persistence\CatalogReviewTargets;
use Modules\Reviews\Infrastructure\Persistence\Review;

class ReviewsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ReviewTargets::class, CatalogReviewTargets::class);
        $this->app->singleton(ReviewService::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Persistence/Migrations');

        Route::model('review', Review::class);

        Route::middleware('api')
            ->prefix('api/v1')
            ->group(__DIR__.'/../../Presentation/Http/Routes/api.php');
    }
}
