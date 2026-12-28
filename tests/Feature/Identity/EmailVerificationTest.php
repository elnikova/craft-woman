<?php

use App\Enums\Role;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use App\Support\EmailVerificationLink;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Modules\Identity\Application\Services\AccountService;
use Modules\Identity\Domain\MakerStatus;
use Modules\Identity\Infrastructure\Persistence\MakerProfile;
use Modules\Marketplace\Infrastructure\Persistence\Product;

uses()->group('account');

beforeEach(function () {
    config(['app.url' => 'https://craft.test']);
    Notification::fake();
    $this->user = User::factory()->unverified()->create(['email' => 'dasha@test.local', 'password' => 'old-password', 'locale' => 'uk']);
});

/** @param array<string, mixed> $link */
function openVerificationLink(array $link): TestResponse
{
    return test()->postJson('/api/v1/verify-email', $link, ['Accept-Language' => 'uk']);
}

function changeEmail(User $user, string $email): TestResponse
{
    return test()->actingAs($user)->patchJson('/api/v1/me/account', ['email' => $email, 'current_password' => 'old-password']);
}

test('registration sends the link and leaves the address unconfirmed', function (string $role) {
    $this->postJson('/api/v1/register', [
        'name' => 'Олена', 'email' => 'Olena@test.local', 'password' => 'password-1', 'password_confirmation' => 'password-1', 'role' => $role,
    ])->assertCreated()->assertJsonPath('data.email_verified', false);

    Notification::assertSentToTimes(User::where('email', 'olena@test.local')->sole(), VerifyEmailNotification::class, 1);
})->with(['buyer', 'master']);

test('the e-mail is in the user\'s language with a working link', function (string $locale, string $subject, string $page) {
    $this->user->update(['locale' => $locale]);
    app()->setLocale($locale);
    $mail = (new VerifyEmailNotification)->toMail($this->user);

    expect($mail->subject)->toBe($subject)
        ->and($mail->actionUrl)->toStartWith("https://craft.test{$page}?user={$this->user->uuid}&expires=")
        ->and(implode(' ', $mail->outroLines))->toContain('24');

    // The SPA passes the query on as strings
    parse_str((string) parse_url($mail->actionUrl, PHP_URL_QUERY), $link);
    openVerificationLink($link)->assertOk()->assertJsonPath('message', 'Пошту підтверджено.');
    expect($this->user->fresh()->hasVerifiedEmail())->toBeTrue();
})->with([
    'Ukrainian' => ['uk', 'Підтвердьте пошту на Craft Woman', '/verify-email'],
    'English' => ['en', 'Confirm your e-mail for Craft Woman', '/en/verify-email'],
]);

test('opening the link again is fine and keeps the first date', function () {
    $link = EmailVerificationLink::parameters($this->user);
    openVerificationLink($link)->assertOk();
    $first = $this->user->fresh()->email_verified_at;
    $this->travel(1)->hours();

    openVerificationLink($link)->assertOk();
    expect($this->user->fresh()->email_verified_at->equalTo($first))->toBeTrue();
});

test('the link works for 24 hours', function (int $minutes, int $status) {
    $link = EmailVerificationLink::parameters($this->user);
    $this->travel($minutes)->minutes();

    openVerificationLink($link)->assertStatus($status);
    expect($this->user->fresh()->hasVerifiedEmail())->toBe($status === 200);
})->with(['just before' => [24 * 60 - 1, 200], 'just after' => [24 * 60 + 1, 422]]);

test('a changed link is refused', function (Closure $change) {
    $link = $change(EmailVerificationLink::parameters($this->user));

    openVerificationLink($link)->assertStatus(422)
        ->assertJsonPath('message', 'Посилання для підтвердження недійсне або застаріло. Запросіть нове у своєму кабінеті.');
    expect(User::whereNotNull('email_verified_at')->exists())->toBeFalse();
})->with([
    'signature' => [fn (array $l) => ['signature' => str_repeat('0', 64)] + $l],
    'later expiry' => [fn (array $l) => ['expires' => $l['expires'] + 3600] + $l],
    'another user' => [fn (array $l) => ['user' => User::factory()->unverified()->create()->uuid] + $l],
    'unknown user' => [fn (array $l) => ['user' => '00000000-0000-4000-8000-000000000000'] + $l],
    'not a uuid' => [fn (array $l) => ['user' => 'x'] + $l],
    'arrays' => [fn (array $l) => ['user' => ['a'], 'expires' => ['b'], 'signature' => ['c']]],
    'empty' => [fn (array $l) => []],
]);

test('changing the address sends a link there and makes the old one useless', function () {
    $old = EmailVerificationLink::parameters($this->user);

    changeEmail($this->user, 'new@test.local')->assertOk()->assertJsonPath('data.email_verified', false);

    Notification::assertSentToTimes($this->user, VerifyEmailNotification::class, 1);
    openVerificationLink($old)->assertStatus(422);
    openVerificationLink(EmailVerificationLink::parameters($this->user->fresh()))->assertOk();
});

test('other settings send nothing', function () {
    $this->actingAs($this->user)->patchJson('/api/v1/me/account', ['name' => 'Дарія К.', 'email' => 'DASHA@test.local'])->assertOk();

    Notification::assertNothingSent();
});

test('the link can be requested again, but not for a confirmed address', function () {
    $this->postJson('/api/v1/me/email-verification')->assertUnauthorized();

    $this->actingAs($this->user)->postJson('/api/v1/me/email-verification')->assertOk()->assertJsonPath('data.email_verified', false);
    Notification::assertSentToTimes($this->user, VerifyEmailNotification::class, 1);

    $this->user->markEmailAsVerified();
    $this->postJson('/api/v1/me/email-verification')->assertOk()->assertJsonPath('data.email_verified', true);
    Notification::assertSentToTimes($this->user, VerifyEmailNotification::class, 1);
});

test('five e-mails an hour per account, address changes included', function () {
    $this->actingAs($this->user);
    foreach (range(1, 4) as $i) {
        $this->postJson('/api/v1/me/email-verification')->assertOk();
    }
    changeEmail($this->user, 'fifth@test.local')->assertOk();

    $this->postJson('/api/v1/me/email-verification', [], ['Accept-Language' => 'uk'])->assertStatus(429)->assertHeader('Retry-After')
        ->assertJsonPath('message', fn (string $m) => str_starts_with($m, 'Забагато дій поспіль.'));
    changeEmail($this->user, 'sixth@test.local')->assertStatus(429);
    // Nothing was saved, and the name can still be changed
    expect($this->user->fresh()->email)->toBe('fifth@test.local');
    $this->actingAs($this->user->fresh())->patchJson('/api/v1/me/account', ['name' => 'Дарія К.'])->assertOk();
    Notification::assertSentToTimes($this->user, VerifyEmailNotification::class, 5);

    $this->travel(61)->minutes();
    $this->postJson('/api/v1/me/email-verification')->assertOk();
});

test('the queued job holds no signature', function () {
    Notification::swap(new ChannelManager(app()));
    config(['queue.default' => 'database']);

    $this->user->notify(new VerifyEmailNotification);

    expect(DB::table('jobs')->sole()->payload)->not->toContain('signature');
});

test('a maker profile goes to review only from a confirmed address', function (MakerStatus $status) {
    $profile = MakerProfile::factory()->for($this->user)->status($status)->create();
    $this->actingAs($this->user);

    $this->postJson('/api/v1/me/maker-profile/submit', [], ['Accept-Language' => 'uk'])->assertStatus(409)
        ->assertJsonPath('message', fn (string $m) => str_starts_with($m, 'Спершу підтвердьте пошту'));
    expect($profile->fresh()->status)->toBe($status);

    openVerificationLink(EmailVerificationLink::parameters($this->user))->assertOk();
    $this->actingAs($this->user->fresh())->postJson('/api/v1/me/maker-profile/submit')->assertOk()->assertJsonPath('data.status', 'pending_review');
})->with([MakerStatus::Draft, MakerStatus::Rejected]);

test('an unconfirmed address doesn\'t stop signing in', function () {
    $this->postJson('/api/v1/login', ['email' => 'dasha@test.local', 'password' => 'old-password'])->assertOk();
});

test('a confirmation of the old address during the change doesn\'t confirm the new one', function () {
    // The settings request has read the user before the link is opened
    $stale = User::findOrFail($this->user->uuid);
    openVerificationLink(EmailVerificationLink::parameters($this->user))->assertOk();

    app(AccountService::class)->updateProfile($stale, ['email' => 'new@test.local']);

    expect($this->user->fresh())->email->toBe('new@test.local')->email_verified_at->toBeNull();
});

test('the e-mail is really delivered in the user\'s language, not in that of the request', function () {
    Notification::swap(new ChannelManager(app()));
    $this->user->update(['locale' => 'en']);

    $this->actingAs($this->user)->postJson('/api/v1/me/email-verification', [], ['Accept-Language' => 'uk'])->assertOk();

    $message = app('mailer')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
    expect($message->getSubject())->toBe('Confirm your e-mail for Craft Woman')
        ->and($message->getTo()[0]->getAddress())->toBe('dasha@test.local')
        ->and($message->getTextBody())->toContain('https://craft.test/en/verify-email?user=');
});

test('a request that turns out to be the sixth when counted is refused', function () {
    // Parallel requests: each is judged by its own number, not by a count read earlier
    $limiter = RateLimiter::partialMock();
    $limiter->shouldReceive('hit')->once()->andReturn(6);
    $limiter->shouldReceive('availableIn')->andReturn(60);

    $this->actingAs($this->user)->postJson('/api/v1/me/email-verification')->assertStatus(429);
    Notification::assertNothingSent();
});

test('registration succeeds when the e-mail can\'t be sent', function () {
    Exceptions::fake();
    Notification::shouldReceive('send')->once()->andThrow(new RuntimeException('The queue is down'));

    $this->postJson('/api/v1/register', [
        'name' => 'Олена', 'email' => 'olena@test.local', 'password' => 'password-1', 'password_confirmation' => 'password-1', 'role' => 'buyer',
    ])->assertCreated()->assertJsonPath('data.email_verified', false);

    $this->assertAuthenticatedAs(User::where('email', 'olena@test.local')->sole(), 'web');
    Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'The queue is down');
});

test('an unconfirmed address doesn\'t stop buying', function () {
    $this->user->update(['role' => Role::Buyer]);
    $maker = MakerProfile::factory()->approved()->create(['country_code' => 'UA']);
    $maker->forceFill(['cod_enabled' => true, 'delivery_domestic_minor' => 400])->save();
    $product = Product::factory()->published()->create(['maker_profile_uuid' => $maker->uuid]);
    $product->variants()->first()->update(['stock' => 1]);
    $this->actingAs($this->user);

    $this->postJson('/api/v1/cart/items', ['product_uuid' => $product->uuid])->assertCreated();
    $this->postJson('/api/v1/checkout', ['payment_method' => 'cash_on_delivery', 'delivery' => address()])->assertCreated();
});

test('an approved maker stays approved after changing the address', function () {
    $profile = MakerProfile::factory()->for($this->user)->approved()->create();

    changeEmail($this->user, 'new@test.local')->assertOk()->assertJsonPath('data.email_verified', false);

    expect($profile->fresh()->status)->toBe(MakerStatus::Approved);
    $this->getJson("/api/v1/makers/{$profile->slug}")->assertOk();
});
