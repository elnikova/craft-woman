<?php

namespace Modules\Identity\Infrastructure\Providers;

use App\Events\RatingChanged;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Identity\Application\Contracts\MakerDirectory;
use Modules\Identity\Application\Listeners\StoreMakerRating;
use Modules\Identity\Application\Services\AccountService;
use Modules\Identity\Application\Services\MakerProfileService;
use Modules\Identity\Application\Services\UserAdminService;
use Modules\Identity\Infrastructure\Persistence\EloquentMakerDirectory;
use Modules\Identity\Infrastructure\Persistence\MakerProfile;
use Modules\Identity\Policies\MakerProfilePolicy;

class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(MakerProfileService::class);
        $this->app->singleton(AccountService::class);
        $this->app->singleton(UserAdminService::class);
        $this->app->singleton(MakerDirectory::class, EloquentMakerDirectory::class);
    }

    public function boot(): void
    {
        Event::listen(RatingChanged::class, StoreMakerRating::class);
        $this->loadMigrationsFrom(__DIR__.'/../Persistence/Migrations');

        Gate::policy(MakerProfile::class, MakerProfilePolicy::class);
        Gate::define('manage-users', fn (User $user) => $user->isAdmin());
        // Reviews and community posts and comments
        Gate::define('moderate-content', fn (User $user) => $user->isAdmin());

        Route::middleware('api')
            ->prefix('api/v1')
            ->group(__DIR__.'/../../Presentation/Http/Routes/api.php');
    }
}
