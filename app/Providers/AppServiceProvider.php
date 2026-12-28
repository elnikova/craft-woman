<?php

namespace App\Providers;

use App\Support\EmailAddress;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Pdo\Sqlite;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->rateLimits();
        $this->unicodeLowerOnSqlite();

        // Development and tests fail loudly on lazy loading (N+1), unknown attributes and missing ones
        Model::shouldBeStrict(! $this->app->isProduction());
    }

    /**
     * SQLite's lower() folds only ASCII letters; search (App\Support\Search) relies on it for Cyrillic.
     * A user function with the same name replaces the built-in one for this connection.
     */
    private function unicodeLowerOnSqlite(): void
    {
        Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event) {
            if ($event->connection->getDriverName() !== 'sqlite') {
                return;
            }
            $pdo = $event->connection->getPdo();
            $lower = fn ($value) => $value === null ? null : mb_strtolower((string) $value);
            if ($pdo instanceof Sqlite) {
                $pdo->createFunction('lower', $lower, 1, \PDO::SQLITE_DETERMINISTIC);
            } else {
                $pdo->sqliteCreateFunction('lower', $lower, 1, \PDO::SQLITE_DETERMINISTIC);
            }
        });
    }

    /**
     * Named limits for the `throttle:<name>` middleware. Over the limit the API answers 429 with a
     * translated message (bootstrap/app.php).
     */
    private function rateLimits(): void
    {
        // Password guessing: 5 tries a minute for one e-mail from one address, 20 a minute per address
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by($this->emailAndIp($request)),
            Limit::perMinute(20)->by($request->ip()),
        ]);

        // Mass sign-ups from one address
        RateLimiter::for('register', fn (Request $request) => Limit::perHour(10)->by($request->ip()));

        // Reset e-mails: 5 per 15 minutes for one e-mail from one address, 20 an hour per address.
        // The password broker also sends at most one e-mail a minute to an account.
        RateLimiter::for('forgot-password', fn (Request $request) => [
            Limit::perMinutes(15, 5)->by($this->emailAndIp($request)),
            Limit::perHour(20)->by($request->ip()),
        ]);

        // Guessing reset tokens
        RateLimiter::for('reset-password', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        // Confirming an address by the link from the e-mail
        RateLimiter::for('verify-email', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));

        // Things other people see or are notified about: posts, comments, reviews, follows
        RateLimiter::for('social', fn (Request $request) => Limit::perMinute(20)->by($request->user()?->uuid ?: $request->ip()));

        // Cheap toggles (likes)
        RateLimiter::for('reactions', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->uuid ?: $request->ip()));
    }

    /** Limits run before the form request, so the input is not normalized or validated yet. */
    private function emailAndIp(Request $request): string
    {
        $email = EmailAddress::normalize($request->input('email'));

        // A non-string e-mail is refused by validation, which runs later
        return (is_string($email) ? $email : '').'|'.$request->ip();
    }
}
