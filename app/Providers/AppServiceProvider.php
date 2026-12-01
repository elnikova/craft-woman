<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->rateLimits();
    }

    /**
     * Named limits for the `throttle:<name>` middleware. Over the limit the API answers 429 with a
     * translated message (bootstrap/app.php).
     */
    private function rateLimits(): void
    {
        // Password guessing: 5 tries a minute for one e-mail from one address, 20 a minute per address
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(20)->by($request->ip()),
        ]);

        // Mass sign-ups from one address
        RateLimiter::for('register', fn (Request $request) => Limit::perHour(10)->by($request->ip()));

        // Things other people see or are notified about: posts, comments, reviews, follows
        RateLimiter::for('social', fn (Request $request) => Limit::perMinute(20)->by($request->user()?->uuid ?: $request->ip()));

        // Cheap toggles (likes)
        RateLimiter::for('reactions', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->uuid ?: $request->ip()));
    }
}
