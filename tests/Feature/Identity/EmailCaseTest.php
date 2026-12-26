<?php

use App\Http\Controllers\Api\AuthController;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as GoogleUser;

uses()->group('account');

function registerWithEmail(mixed $email): TestResponse
{
    return test()->postJson('/api/v1/register', [
        'name' => 'Олена', 'email' => $email, 'password' => 'password123', 'password_confirmation' => 'password123',
    ]);
}

/** Writes past the model, like accounts created before e-mails were lowercased */
function insertRawUser(string $email): string
{
    DB::table('users')->insert([
        'uuid' => $uuid = (string) Str::uuid(), 'name' => 'Олена', 'email' => $email, 'password' => 'x', 'role' => 'buyer',
    ]);

    return $uuid;
}

function lowercaseEmailsMigration(): Migration
{
    return require database_path('migrations/2026_12_26_100001_lowercase_user_emails.php');
}

test('sign-in ignores the letter case used at registration', function (string $registered, string $signIn, string $stored) {
    registerWithEmail($registered)->assertSuccessful()->assertJsonPath('data.email', $stored);
    expect(DB::table('users')->value('email'))->toBe($stored);

    auth()->guard('web')->logout();
    $this->postJson('/api/v1/login', ['email' => $signIn, 'password' => 'password123'])
        ->assertOk()->assertJsonPath('data.email', $stored);
})->with([
    'registered mixed, signs in lower' => ['Olena@Example.com', 'olena@example.com', 'olena@example.com'],
    'registered lower, signs in mixed' => ['olena@example.com', 'OLENA@Example.com', 'olena@example.com'],
    'Cyrillic' => ['Олена@Example.com', 'олена@example.com', 'олена@example.com'],
]);

test('the model stores e-mails in lower case', function () {
    $user = User::factory()->create(['email' => ' Olena@Example.com ']);
    expect($user->email)->toBe('olena@example.com')
        ->and(DB::table('users')->value('email'))->toBe('olena@example.com');

    $user->forceFill(['email' => 'NEW@Example.com'])->save();
    expect(DB::table('users')->value('email'))->toBe('new@example.com');
});

test('an address taken in another case can\'t be registered', function () {
    User::factory()->create(['email' => 'olena@example.com']);

    registerWithEmail('Olena@Example.com')->assertStatus(422)->assertJsonValidationErrors('email');
    expect(User::query()->count())->toBe(1);
});

test('a reset link requested in another case arrives and works', function () {
    Notification::fake();
    $user = User::factory()->create(['email' => 'olena@example.com']);

    $this->postJson('/api/v1/forgot-password', ['email' => 'OLENA@example.com'])->assertOk();

    $notification = Notification::sent($user, ResetPasswordNotification::class)->sole();
    parse_str((string) parse_url($notification->toMail($user)->actionUrl, PHP_URL_QUERY), $link);
    expect($link['email'])->toBe('olena@example.com');

    $this->postJson('/api/v1/reset-password', [
        'token' => $link['token'], 'email' => 'Olena@Example.com', 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1',
    ])->assertOk();
    $this->postJson('/api/v1/login', ['email' => $link['email'], 'password' => 'new-password-1'])->assertOk();
});

test('settings refuse an address taken in another case', function () {
    User::factory()->create(['email' => 'taken@example.com']);
    $user = User::factory()->create(['email' => 'olena@example.com']);

    $this->actingAs($user)->patchJson('/api/v1/me/account', ['email' => 'Taken@Example.com', 'current_password' => 'password'])
        ->assertStatus(422)->assertJsonValidationErrors('email');
    expect($user->fresh()->email)->toBe('olena@example.com');
});

test('a new address in mixed case needs the password and is stored in lower case', function () {
    $user = User::factory()->create(['email' => 'olena@example.com', 'email_verified_at' => now()]);

    $this->actingAs($user)->patchJson('/api/v1/me/account', ['email' => 'New@Example.com'])
        ->assertStatus(422)->assertJsonValidationErrors('current_password');
    expect($user->fresh()->email)->toBe('olena@example.com');

    $this->actingAs($user)->patchJson('/api/v1/me/account', ['email' => 'New@Example.com', 'current_password' => 'password'])
        ->assertOk()->assertJsonPath('data.email', 'new@example.com');
    expect(DB::table('users')->value('email'))->toBe('new@example.com')
        ->and($user->fresh()->email_verified_at)->toBeNull();
});

test('changing only the case of your own address changes nothing', function () {
    $user = User::factory()->create(['email' => 'olena@example.com', 'email_verified_at' => now()]);

    // No password needed: the address is the same
    $this->actingAs($user)->patchJson('/api/v1/me/account', ['email' => 'Olena@Example.com'])
        ->assertOk()->assertJsonPath('data.email', 'olena@example.com')->assertJsonPath('data.email_verified', true);
    expect($user->fresh()->email_verified_at)->not->toBeNull();
});

test('an e-mail that is not a string is a validation error', function (string $method, string $path) {
    $this->actingAs(User::factory()->create());

    $this->json($method, "/api/v1/{$path}", ['email' => ['Olena@example.com'], 'password' => 'password'])
        ->assertStatus(422)->assertJsonValidationErrors('email');
})->with([
    'login' => ['POST', 'login'],
    'register' => ['POST', 'register'],
    'forgot password' => ['POST', 'forgot-password'],
    'reset password' => ['POST', 'reset-password'],
    'settings' => ['PATCH', 'me/account'],
]);

test('Google sign-in finds the account when Google spells the address in another case', function () {
    // The real routes aren't registered yet; POST, because the SPA route answers every GET
    Route::post('/test/google-callback', [AuthController::class, 'googleCallback']);
    $user = User::factory()->create(['email' => 'olena@example.com']);
    $google = Mockery::mock(GoogleProvider::class);
    $google->shouldReceive('stateless')->andReturnSelf();
    $google->shouldReceive('user')->andReturn(
        (new GoogleUser)->setRaw(['email_verified' => true])->map(['id' => 'g-1', 'name' => 'Олена', 'email' => 'Olena@Example.com']),
    );
    Socialite::shouldReceive('driver')->with('google')->andReturn($google);

    $this->postJson('/test/google-callback', ['code' => 'x'])->assertOk()->assertJsonPath('data.email', 'olena@example.com');
    expect($user->fresh()->oauth_provider_id)->toBe('g-1')
        ->and(User::query()->count())->toBe(1);
});

test('the migration lowercases old accounts and drops reset links that no longer match', function () {
    $mixed = insertRawUser('Olena@Example.com');
    $cyrillic = insertRawUser('Олена@Example.com');
    $lower = insertRawUser('nadia@example.com');
    DB::table('password_reset_tokens')->insert([
        ['email' => 'Olena@Example.com', 'token' => 'a', 'created_at' => now()],
        ['email' => 'nadia@example.com', 'token' => 'b', 'created_at' => now()],
    ]);

    lowercaseEmailsMigration()->up();

    expect(DB::table('users')->pluck('email', 'uuid')->all())->toEqual([
        $mixed => 'olena@example.com', $cyrillic => 'олена@example.com', $lower => 'nadia@example.com',
    ])->and(DB::table('password_reset_tokens')->pluck('email')->all())->toBe(['nadia@example.com']);
});

test('the migration stops when accounts differ only by case', function () {
    foreach (['Olena@example.com', 'olena@example.com', 'Nadia@example.com', 'NADIA@example.com', 'Iryna@example.com'] as $email) {
        insertRawUser($email);
    }
    DB::table('password_reset_tokens')->insert(['email' => 'Iryna@example.com', 'token' => 'a', 'created_at' => now()]);
    $before = DB::table('users')->orderBy('uuid')->pluck('email', 'uuid')->all();

    expect(fn () => lowercaseEmailsMigration()->up())->toThrow(function (RuntimeException $e) {
        expect($e->getMessage())->toContain('2 group(s)')
            ->toContain('SELECT lower(trim(email)), count(*) FROM users GROUP BY lower(trim(email)) HAVING count(*) > 1')
            ->not->toContain('@');
    });

    expect(DB::table('users')->orderBy('uuid')->pluck('email', 'uuid')->all())->toBe($before)
        ->and(DB::table('password_reset_tokens')->count())->toBe(1);
});

test('the migration works on SQLite too', function () {
    $default = DB::getDefaultConnection();
    config(['database.connections.email_case' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
    DB::setDefaultConnection('email_case');

    try {
        Schema::create('users', function (Blueprint $table) {
            $table->uuid('uuid');
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role');
        });
        Schema::create('password_reset_tokens', fn (Blueprint $table) => $table->string('email')->primary());
        insertRawUser('Олена@Example.com');

        lowercaseEmailsMigration()->up();
        expect(DB::table('users')->pluck('email')->all())->toBe(['олена@example.com']);

        insertRawUser('ОЛЕНА@example.com');
        expect(fn () => lowercaseEmailsMigration()->up())->toThrow(RuntimeException::class, '1 group(s)');
        expect(DB::table('users')->count())->toBe(2);
    } finally {
        DB::setDefaultConnection($default);
        DB::purge('email_case');
    }
});
