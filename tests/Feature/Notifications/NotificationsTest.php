<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Modules\Identity\Infrastructure\Persistence\MakerProfile;
use Modules\Marketplace\Infrastructure\Persistence\Product;
use Modules\Notifications\Application\Notifications\PlatformNotification;
use Modules\Notifications\Application\Services\NotificationService;
use Modules\Notifications\Domain\NotificationType;
use Modules\Orders\Infrastructure\Persistence\Order;
use Modules\Orders\Infrastructure\Persistence\OrderGroup;
use Modules\Workshops\Infrastructure\Persistence\Workshop;

uses()->group('notifications');

beforeEach(function () {
    $this->buyer = User::factory()->create(['role' => Role::Buyer, 'name' => 'Ірина']);
    $this->maker = MakerProfile::factory()->approved()->create(['country_code' => 'UA', 'display_name' => 'Глиняна хата']);
    $this->maker->forceFill(['cod_enabled' => true, 'delivery_domestic_minor' => 400])->save();
    $this->cup = Product::factory()->published()->create(['maker_profile_uuid' => $this->maker->uuid, 'price_amount_minor' => 2800]);

    // Every message that left, as "user uuid|type|channel"
    $this->sent = collect();
    Event::listen(NotificationSent::class, function (NotificationSent $e) {
        if ($e->notification instanceof PlatformNotification) {
            $this->sent->push("{$e->notifiable->uuid}|{$e->notification->type->value}|{$e->channel}");
        }
    });
});

/** Types the user has in the account (several can share a timestamp, so compare without order) */
function inbox(User $user): array
{
    return $user->notifications()->oldest()->pluck('type')->all();
}

function buy(object $test, User $buyer, Product $p, string $method = 'online'): string
{
    signIn($test, $buyer)->postJson('/api/v1/cart/items', ['product_uuid' => $p->uuid])->assertCreated();

    return $test->postJson('/api/v1/checkout', ['payment_method' => $method, 'delivery' => address()])->assertCreated()->json('data.order_number');
}

// ---------- Orders ----------

test('an online order: the buyer hears about it at once, the maker only once it is paid', function () {
    $number = buy($this, $this->buyer, $this->cup);

    expect(inbox($this->buyer))->toEqualCanonicalizing(['order_placed'])
        ->and(inbox($this->maker->user))->toEqualCanonicalizing([]);
    $placed = $this->buyer->notifications()->first();
    expect($placed->data['params']['number'])->toBe($number)
        ->and($placed->data['params']['due_at'])->not->toBeNull()
        ->and($placed->data['path'])->toBe("/account/orders/{$number}");

    $this->postJson("/api/v1/me/orders/{$number}/test-payment")->assertOk();
    expect(inbox($this->buyer))->toEqualCanonicalizing(['order_placed', 'order_paid'])
        ->and(inbox($this->maker->user))->toEqualCanonicalizing(['sale_new']);

    // Transactional messages go to both channels
    expect($this->sent)->toContain("{$this->buyer->uuid}|order_paid|mail", "{$this->maker->user_uuid}|sale_new|mail");
});

test('shipping, delivery and a maker cancellation reach the buyer', function () {
    $number = buy($this, $this->buyer, $this->cup);
    $this->postJson("/api/v1/me/orders/{$number}/test-payment")->assertOk();
    $group = OrderGroup::query()->firstOrFail();

    signIn($this, $this->maker->user)->postJson("/api/v1/me/sales/{$group->uuid}/ship", ['tracking_number' => '20450012345678'])->assertOk();
    $this->postJson("/api/v1/me/sales/{$group->uuid}/deliver")->assertOk();

    $shipped = $this->buyer->notifications()->where('type', 'order_shipped')->first();
    expect($shipped->data['params'])->toMatchArray(['maker' => 'Глиняна хата', 'tracking' => '20450012345678'])
        ->and(inbox($this->buyer))->toEqualCanonicalizing(['order_placed', 'order_paid', 'order_shipped', 'order_delivered']);

    // Another order, cancelled by the maker with a reason
    $second = buy($this, $this->buyer, $this->cup);
    $this->postJson("/api/v1/me/orders/{$second}/test-payment")->assertOk();
    $group = Order::query()->where('order_number', $second)->firstOrFail()->groups()->firstOrFail();
    signIn($this, $this->maker->user)->postJson("/api/v1/me/sales/{$group->uuid}/cancel", ['reason' => 'Чашка розбилась під час випалу'])->assertOk();

    expect($this->buyer->notifications()->where('type', 'order_cancelled')->first()->data['params']['note'])->toBe('Чашка розбилась під час випалу');
});

test('payment on delivery: the maker hears at once and when the customer cancels', function () {
    $number = buy($this, $this->buyer, $this->cup, 'cash_on_delivery');
    expect(inbox($this->maker->user))->toEqualCanonicalizing(['sale_new']);

    $this->postJson("/api/v1/me/orders/{$number}/cancel")->assertOk();
    expect(inbox($this->maker->user))->toEqualCanonicalizing(['sale_new', 'sale_cancelled']);
});

test('an unpaid order gets one reminder and a message when it expires', function () {
    $number = buy($this, $this->buyer, $this->cup);
    $order = Order::query()->where('order_number', $number)->firstOrFail();

    Artisan::call('orders:remind-unpaid');
    expect(inbox($this->buyer))->toEqualCanonicalizing(['order_placed']); // a day is left: too early

    $order->update(['payment_due_at' => now()->addHours(2)]);
    Artisan::call('orders:remind-unpaid');
    Artisan::call('orders:remind-unpaid');
    expect(inbox($this->buyer))->toEqualCanonicalizing(['order_placed', 'payment_reminder']);

    $order->update(['payment_due_at' => now()->subMinute()]);
    Artisan::call('orders:expire-unpaid');
    expect(inbox($this->buyer))->toEqualCanonicalizing(['order_placed', 'payment_reminder', 'order_expired'])
        ->and(inbox($this->maker->user))->toEqualCanonicalizing([]);
});

// ---------- Workshops ----------

test('workshop participants hear about a new time, a reminder and a cancellation', function () {
    $w = Workshop::factory()->published()->create(['maker_profile_uuid' => $this->maker->uuid, 'timezone' => 'Europe/Kyiv']);
    signIn($this, $this->buyer)->postJson('/api/v1/cart/items', ['workshop_uuid' => $w->uuid])->assertCreated();
    $number = $this->postJson('/api/v1/checkout', ['payment_method' => 'online'])->assertCreated()->json('data.order_number');
    $this->postJson("/api/v1/me/orders/{$number}/test-payment")->assertOk();

    $session = $w->sessions()->firstOrFail();
    $day = now('Europe/Kyiv')->addDays(12)->format('Y-m-d');
    signIn($this, $this->maker->user)->putJson("/api/v1/me/workshop-sessions/{$session->uuid}", ['starts_at' => "{$day}T10:00", 'ends_at' => "{$day}T12:00"])->assertOk();
    $moved = $this->buyer->notifications()->where('type', 'workshop_rescheduled')->firstOrFail();
    expect($moved->data['params']['timezone'])->toBe('Europe/Kyiv')
        ->and($moved->data['path'])->toBe("/workshops/{$w->slug}");

    // Same time again: nothing new
    $this->putJson("/api/v1/me/workshop-sessions/{$session->uuid}", ['starts_at' => "{$day}T10:00", 'ends_at' => "{$day}T13:00"])->assertOk();
    expect($this->buyer->notifications()->where('type', 'workshop_rescheduled')->count())->toBe(1);

    $session->refresh()->update(['starts_at' => now()->addHours(20), 'ends_at' => now()->addHours(22)]);
    Artisan::call('workshops:send-reminders');
    Artisan::call('workshops:send-reminders');
    expect($this->buyer->notifications()->where('type', 'workshop_reminder')->count())->toBe(1);

    $this->postJson("/api/v1/me/workshops/{$w->uuid}/cancel", ['reason' => 'Захворіла, перенесемо на весну'])->assertOk();
    expect($this->buyer->notifications()->where('type', 'workshop_cancelled')->firstOrFail()->data['params']['note'])->toBe('Захворіла, перенесемо на весну');
});

// ---------- Moderation ----------

test('the maker learns the moderation result', function () {
    $draft = Product::factory()->create(['maker_profile_uuid' => $this->maker->uuid, 'status' => 'pending_review', 'name' => 'Глечик']);
    $admin = User::factory()->create(['role' => Role::Admin]);

    signIn($this, $admin)->postJson("/api/v1/admin/products/{$draft->uuid}/reject", ['note' => 'Додайте фото збоку'])->assertOk();
    $n = $this->maker->user->notifications()->firstOrFail();
    expect($n->type)->toBe('moderation_rejected')
        ->and($n->data['params'])->toMatchArray(['kind' => 'product', 'title' => 'Глечик', 'note' => 'Додайте фото збоку'])
        ->and($n->data['path'])->toBe("/account/products/{$draft->uuid}");
});

// ---------- Inbox and preferences ----------

test('the inbox lists, counts and marks notifications as read', function () {
    buy($this, $this->buyer, $this->cup);
    buy($this, $this->buyer, $this->cup);

    signIn($this, $this->buyer)->getJson('/api/v1/me/notifications/unread-count')->assertJsonPath('data.unread', 2);
    $list = $this->getJson('/api/v1/me/notifications')->assertOk()
        ->assertJsonPath('data.0.type', 'order_placed')
        ->assertJsonPath('meta.unread', 2);
    $id = $list->json('data.0.id');

    $this->postJson("/api/v1/me/notifications/{$id}/read")->assertOk()->assertJsonPath('data.read_at', fn ($v) => $v !== null);
    $this->getJson('/api/v1/me/notifications?unread=1')->assertJsonCount(1, 'data');

    // Someone else's notification is not found
    signIn($this, $this->maker->user)->postJson("/api/v1/me/notifications/{$id}/read")->assertNotFound();

    signIn($this, $this->buyer)->postJson('/api/v1/me/notifications/read-all')->assertJsonPath('data.unread', 0);
    $this->getJson('/api/v1/me/notifications/unread-count')->assertJsonPath('data.unread', 0);
});

test('only optional notifications can be switched off, per channel', function () {
    signIn($this, $this->maker->user)->getJson('/api/v1/me/notification-preferences')->assertOk()
        ->assertJsonFragment(['type' => 'order_paid', 'mandatory' => true, 'channels' => ['in_app' => true, 'mail' => true]])
        ->assertJsonFragment(['type' => 'follower_new', 'mandatory' => false, 'channels' => ['in_app' => true, 'mail' => false]]);

    $this->putJson('/api/v1/me/notification-preferences', ['preferences' => [
        'review_new' => ['mail' => false],
        'follower_new' => ['mail' => true],
        'sale_new' => ['mail' => false, 'in_app' => false], // mandatory: ignored
    ]])->assertOk()
        ->assertJsonFragment(['type' => 'review_new', 'mandatory' => false, 'channels' => ['in_app' => true, 'mail' => false]])
        ->assertJsonFragment(['type' => 'sale_new', 'mandatory' => true, 'channels' => ['in_app' => true, 'mail' => true]]);

    $notify = app(NotificationService::class);
    $notify->send($this->maker->user_uuid, NotificationType::ReviewNew, ['kind' => 'product', 'title' => 'Чашка', 'author' => 'Ірина', 'rating' => 5], '/account/reviews');
    $notify->send($this->maker->user_uuid, NotificationType::FollowerNew, ['follower' => 'Ірина']);
    $notify->send($this->maker->user_uuid, NotificationType::SaleNew, ['number' => 'CW-1']);

    expect($this->sent->all())->toBe([
        "{$this->maker->user_uuid}|review_new|database",
        "{$this->maker->user_uuid}|follower_new|database",
        "{$this->maker->user_uuid}|follower_new|mail",
        "{$this->maker->user_uuid}|sale_new|database",
        "{$this->maker->user_uuid}|sale_new|mail",
    ]);
});

test('blocked users are not notified', function () {
    $this->buyer->forceFill(['status' => 'blocked'])->save();
    app(NotificationService::class)->send($this->buyer->uuid, NotificationType::OrderPaid, ['number' => 'CW-1']);

    expect($this->sent)->toBeEmpty();
});

test('the e-mail is written in the reader\'s language and links to their version of the site', function () {
    config(['app.url' => 'https://craft-woman.test']);
    $reader = User::factory()->create(['locale' => 'en', 'name' => 'Anna']);
    $n = new PlatformNotification(NotificationType::OrderShipped, ['number' => 'CW-7', 'maker' => 'Clay House', 'tracking' => 'RR123'], '/account/orders/CW-7', ['mail']);

    app()->setLocale($reader->preferredLocale());
    $mail = $n->toMail($reader);

    expect($mail->subject)->toBe('Order CW-7 shipped')
        ->and($mail->introLines)->toBe(['Clay House has shipped their part of order CW-7.', 'Tracking number: RR123'])
        ->and($mail->actionUrl)->toBe('https://craft-woman.test/en/account/orders/CW-7');

    // Dates are shown in the message's time zone
    app()->setLocale('uk');
    $reminder = new PlatformNotification(NotificationType::WorkshopReminder, ['workshop' => 'Гончарство', 'starts_at' => '2026-12-05T08:00:00+00:00', 'timezone' => 'Europe/Kyiv'], '/workshops/x', ['mail']);
    expect($reminder->toMail($this->buyer)->introLines[0])->toContain('5 грудня, 10:00');
});
