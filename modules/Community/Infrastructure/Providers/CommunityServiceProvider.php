<?php

namespace Modules\Community\Infrastructure\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Community\Application\Services\EngagementService;
use Modules\Community\Application\Services\FollowService;
use Modules\Community\Application\Services\PostService;
use Modules\Community\Infrastructure\Persistence\Post;
use Modules\Community\Infrastructure\Persistence\PostComment;
use Modules\Community\Infrastructure\Persistence\PostImage;

class CommunityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PostService::class);
        $this->app->singleton(EngagementService::class);
        $this->app->singleton(FollowService::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Persistence/Migrations');

        Route::model('post', Post::class);
        Route::model('postImage', PostImage::class);
        Route::model('comment', PostComment::class);

        Route::middleware('api')
            ->prefix('api/v1')
            ->group(__DIR__.'/../../Presentation/Http/Routes/api.php');
    }
}
