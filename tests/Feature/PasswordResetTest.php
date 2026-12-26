<?php

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Carbon\CarbonInterval;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Modules\Identity\Domain\UserStatus;

uses()->group('account');

beforeEach(function () {
    config(['app.url' => 'https://craft.test']);
    $this->user = User::factory()->create(['name' => 'Дарія', 'email' => 'dasha+shop@test.local', 'password' => 'old-password', 'locale' => 'uk']);
});

function forgotPassword(string $email, string $language = 'uk'): TestResponse
{
    return test()->postJson('/api/v1/forgot-password', ['email' => $email], ['Accept-Language' => $language]);
}

/** @param array<string, mixed> $data */
function resetPassword(string $token, array $data = [], string $language = 'uk'): TestResponse
{
    return test()->postJson('/api/v1/reset-password', array_merge([
        'token' => $token,
        'email' => 'dasha+shop@test.local',
        'password' => 'new-password-1',
        'password_confirmation' => 'new-password-1',
    ], $data), ['Accept-Language' => $language]);
}

function sentNotification(User $user): ResetPasswordNotification
{
    return Notification::sent($user, ResetPasswordNotification::class)->sole();
}

test('the answer is the same for a known, an unknown and a recently mailed address', function () {
    Notification::fake();
    $known = forgotPassword('dasha+shop@test.local')->assertOk();
    $throttled = forgotPassword('dasha+shop@test.local')->assertOk();
    $unknown = forgotPassword('nobody@test.local')->assertOk();

    expect($known->json('message'))->toStartWith('Якщо акаунт із цією поштою існує')
        ->and($throttled->getContent())->toBe($known->getContent())
        ->and($unknown->getContent())->toBe($known->getContent());
    // One e-mail in total: nothing for the unknown address or the repeated request
    Notification::assertSentTimes(ResetPasswordNotification::class, 1);
});

test('a malformed or missing e-mail is refused', function (mixed $email) {
    $this->postJson('/api/v1/forgot-password', ['email' => $email])
        ->assertStatus(422)->assertJsonValidationErrors('email');
})->with(['malformed' => 'not-an-email', 'missing' => null, 'not a string' => [['a@test.local']]]);

test('the e-mail is in the user\'s language with a link to the right page', function (string $locale, string $subject, string $page, string $expires) {
    Notification::fake();
    $this->user->update(['locale' => $locale]);
    // The language of the request doesn't matter
    forgotPassword($this->user->email, $locale === 'uk' ? 'en' : 'uk')->assertOk();

    $notification = sentNotification($this->user);
    app()->setLocale($this->user->preferredLocale());
    $mail = $notification->toMail($this->user);

    expect($mail->subject)->toBe($subject)
        ->and($mail->actionUrl)->toBe("https://craft.test{$page}?token={$notification->token}&email=dasha%2Bshop%40test.local")
        ->and(implode(' ', $mail->outroLines))->toContain($expires);
})->with([
    'Ukrainian' => ['uk', 'Зміна пароля на Craft Woman', '/reset-password', '60 хв'],
    'English' => ['en', 'Reset your Craft Woman password', '/en/reset-password', '60 min'],
]);

test('the e-mail is really delivered in the user\'s language', function () {
    $this->user->update(['locale' => 'en']);

    forgotPassword($this->user->email, 'uk')->assertOk();

    $message = app('mailer')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
    expect($message->getSubject())->toBe('Reset your Craft Woman password')
        ->and($message->getTextBody())->toContain('https://craft.test/en/reset-password?token=');
});

test('the queued token is encrypted', function () {
    config(['queue.default' => 'database']);

    $this->user->notify(new ResetPasswordNotification('plain-token'));

    $payload = DB::table('jobs')->sole()->payload;
    expect(new ResetPasswordNotification('x'))->toBeInstanceOf(ShouldBeEncrypted::class)
        ->and($payload)->not->toContain('plain-token')
        ->and(decrypt(json_decode($payload, true)['data']['command'], false))->toContain('plain-token');
});

test('the link from the e-mail sets a new password', function () {
    Notification::fake();
    $this->user->forceFill(['remember_token' => 'old-remember-token'])->save();
    forgotPassword($this->user->email);

    resetPassword(sentNotification($this->user)->token)
        ->assertOk()->assertJsonPath('message', 'Пароль змінено. Увійдіть із новим паролем.');

    $this->assertGuest('web');
    expect($this->user->fresh()->remember_token)->not->toBe('old-remember-token');
    $this->postJson('/api/v1/login', ['email' => $this->user->email, 'password' => 'new-password-1'])->assertOk();
});

test('the old password stops working', function () {
    resetPassword(Password::createToken($this->user))->assertOk();

    $this->postJson('/api/v1/login', ['email' => $this->user->email, 'password' => 'old-password'])
        ->assertStatus(422)->assertJsonValidationErrors('password');
});

test('a link works only once', function () {
    $token = Password::createToken($this->user);
    resetPassword($token)->assertOk();

    resetPassword($token, ['password' => 'another-password-2', 'password_confirmation' => 'another-password-2'])
        ->assertStatus(422)->assertJsonValidationErrors('token');
    expect(Hash::check('new-password-1', $this->user->fresh()->password))->toBeTrue();
});

test('a link expires after 60 minutes', function () {
    $token = Password::createToken($this->user);
    $this->travel(61)->minutes();

    resetPassword($token)->assertStatus(422)->assertJsonValidationErrors('token');
    expect(Hash::check('old-password', $this->user->fresh()->password))->toBeTrue();
});

test('a link still works after 59 minutes', function () {
    $token = Password::createToken($this->user);
    $this->travel(59)->minutes();

    resetPassword($token)->assertOk();
});

test('an unknown e-mail gets the same answer as a bad token', function () {
    Password::createToken($this->user);

    $badToken = resetPassword('wrong')->assertStatus(422)
        ->assertJsonValidationErrors(['token' => 'Посилання для зміни пароля недійсне або застаріло.']);
    $unknown = resetPassword('wrong', ['email' => 'nobody@test.local'])->assertStatus(422);

    expect($unknown->getContent())->toBe($badToken->getContent());
});

test('a reset drops all sessions and API tokens of this user only', function () {
    $other = User::factory()->create();
    foreach (['phone' => $this->user, 'laptop' => $this->user, 'stranger' => $other] as $id => $owner) {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $owner->uuid, 'payload' => '', 'last_activity' => time()]);
    }
    $this->user->createToken('mobile');
    $other->createToken('mobile');

    resetPassword(Password::createToken($this->user))->assertOk();

    expect(DB::table('sessions')->pluck('id')->all())->toBe(['stranger'])
        ->and($this->user->tokens()->count())->toBe(0)
        ->and($other->tokens()->count())->toBe(1);
});

test('a browser that is signed in during the reset is signed out as well', function () {
    config(['session.driver' => 'database']);
    // Requests from the site's own pages use the session
    $this->withHeader('Origin', 'http://localhost');
    $login = $this->postJson('/api/v1/login', ['email' => $this->user->email, 'password' => 'old-password'])->assertOk();
    expect(DB::table('sessions')->where('user_id', $this->user->uuid)->count())->toBe(1);

    $cookie = config('session.cookie');
    $this->withCredentials()->withCookie($cookie, $login->getCookie($cookie)->getValue());
    // A new request starts with fresh guards; the session handler reads the user id from `auth.driver`
    app('auth')->forgetGuards();
    app()->forgetInstance('auth.driver');
    resetPassword(Password::createToken($this->user))->assertOk();

    $this->assertGuest('web');
    expect(DB::table('sessions')->where('user_id', $this->user->uuid)->exists())->toBeFalse();
});

test('a blocked user can\'t sign in after a reset', function () {
    $this->user->forceFill(['status' => UserStatus::Blocked])->save();
    resetPassword(Password::createToken($this->user))->assertOk();

    $this->postJson('/api/v1/login', ['email' => $this->user->email, 'password' => 'new-password-1'])
        ->assertStatus(422)->assertJsonValidationErrors('email');
    $this->assertGuest('web');
});

test('link requests are limited per e-mail, ignoring case', function () {
    foreach (range(1, 5) as $i) {
        forgotPassword('Nobody@test.local')->assertOk();
    }

    forgotPassword('nobody@test.local')->assertStatus(429)->assertHeader('Retry-After')
        ->assertJsonPath('message', fn (string $m) => str_starts_with($m, 'Забагато дій поспіль.'));
    // Another address from the same IP still works
    forgotPassword('somebody@test.local')->assertOk();
});

test('link requests are limited per IP address', function () {
    foreach (range(1, 20) as $i) {
        forgotPassword("nobody{$i}@test.local")->assertOk();
    }

    forgotPassword('nobody21@test.local', 'en')->assertStatus(429)
        ->assertJsonPath('message', fn (string $m) => str_starts_with($m, 'Too many actions in a row.'));
});

test('reset attempts are limited per IP address', function () {
    foreach (range(1, 10) as $i) {
        resetPassword('wrong', ['email' => "nobody{$i}@test.local", 'password' => 'short'])->assertStatus(422);
    }

    resetPassword('wrong')->assertStatus(429)
        ->assertJsonPath('message', fn (string $m) => str_starts_with($m, 'Забагато дій поспіль.'));
    resetPassword('wrong', language: 'en')->assertStatus(429)
        ->assertJsonPath('message', fn (string $m) => str_starts_with($m, 'Too many actions in a row.'));
});

test('a weak or unconfirmed password is refused and keeps the link usable', function (array $data) {
    $token = Password::createToken($this->user);

    resetPassword($token, $data)->assertStatus(422)
        ->assertJsonValidationErrors('password')->assertJsonMissingValidationErrors('token');
    resetPassword($token)->assertOk();
})->with([
    'weak' => [['password' => 'short', 'password_confirmation' => 'short']],
    'unconfirmed' => [['password_confirmation' => 'something-else']],
]);

test('the link is created and sent only after the response', function () {
    Notification::fake();
    $kernel = app(Kernel::class);
    $request = Request::create('/api/v1/forgot-password', 'POST', ['email' => $this->user->email], server: ['HTTP_ACCEPT' => 'application/json']);

    $response = $kernel->handle($request);
    expect($response->getStatusCode())->toBe(200)
        ->and(DB::table('password_reset_tokens')->count())->toBe(0);
    Notification::assertNothingSent();

    $kernel->terminate($request, $response);
    Notification::assertSentTo($this->user, ResetPasswordNotification::class);
});

test('a failed reset is padded to the same time for a known and an unknown e-mail', function (string $email) {
    Password::createToken($this->user);
    Sleep::fake();

    resetPassword('wrong', ['email' => $email])->assertStatus(422)->assertJsonValidationErrors('token');

    // One wait up to the full second; the real work before it takes the rest
    Sleep::assertSleptTimes(1);
    Sleep::assertSlept(fn (CarbonInterval $wait) => $wait->totalMicroseconds > 500_000 && $wait->totalMicroseconds <= 1_000_000);
})->with(['known' => 'dasha+shop@test.local', 'unknown' => 'nobody@test.local']);

test('a successful reset is not padded', function () {
    $token = Password::createToken($this->user);
    Sleep::fake();

    resetPassword($token)->assertOk();

    Sleep::assertNeverSlept();
});

test('a failed reset takes no lock, so parallel attempts don\'t queue up', function () {
    $token = Password::createToken($this->user);
    Sleep::fake();
    $locks = 0;
    DB::listen(function (QueryExecuted $query) use (&$locks) {
        $locks += (int) str_contains($query->sql, 'for update');
    });

    resetPassword('wrong')->assertStatus(422);
    expect($locks)->toBe(0);

    resetPassword($token)->assertOk();
    expect($locks)->toBe(1);
});

test('a token used by a parallel request between the check and the lock changes nothing', function () {
    $token = Password::createToken($this->user);
    $this->user->createToken('mobile');
    DB::table('sessions')->insert(['id' => 'phone', 'user_id' => $this->user->uuid, 'payload' => '', 'last_activity' => time()]);
    $before = $this->user->fresh()->getAttributes();
    Sleep::fake();

    // The transaction starts right after the first check of the token
    $consumed = 0;
    Event::listen(function (TransactionBeginning $event) use (&$consumed) {
        $consumed += DB::table('password_reset_tokens')->delete();
    });

    resetPassword($token)->assertStatus(422)
        ->assertJsonValidationErrors(['token' => 'Посилання для зміни пароля недійсне або застаріло.']);

    Sleep::assertSleptTimes(1);
    expect($consumed)->toBe(1)
        ->and($this->user->fresh()->getAttributes())->toBe($before)
        ->and(DB::table('sessions')->where('id', 'phone')->exists())->toBeTrue()
        ->and($this->user->tokens()->count())->toBe(1);
});

test('a reset that fails halfway changes nothing and keeps the link usable', function () {
    $token = Password::createToken($this->user);
    $broken = true;
    DB::listen(function (QueryExecuted $query) use (&$broken) {
        if ($broken && str_starts_with($query->sql, 'delete from "sessions"')) {
            throw new RuntimeException('The database went away');
        }
    });

    resetPassword($token)->assertStatus(500);
    expect(Hash::check('old-password', $this->user->fresh()->password))->toBeTrue();

    $broken = false;
    resetPassword($token)->assertOk();
});

test('changing the password in the settings cancels a link sent earlier', function () {
    $other = User::factory()->create();
    $token = Password::createToken($this->user);
    $otherToken = Password::createToken($other);

    $this->actingAs($this->user)->putJson('/api/v1/me/password', [
        'current_password' => 'old-password', 'password' => 'settings-password-1', 'password_confirmation' => 'settings-password-1',
    ])->assertOk();

    resetPassword($token)->assertStatus(422)->assertJsonValidationErrors('token');
    expect(Hash::check('settings-password-1', $this->user->fresh()->password))->toBeTrue()
        ->and(Password::tokenExists($other, $otherToken))->toBeTrue();
});
