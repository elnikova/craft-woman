<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Modules\Identity\Infrastructure\Persistence\MakerProfile;
use Modules\Marketplace\Infrastructure\Persistence\Product;
use Modules\Orders\Infrastructure\Persistence\Order;
use Modules\Workshops\Infrastructure\Persistence\Workshop;
use Modules\Workshops\Infrastructure\Persistence\WorkshopBooking;

uses()->group('orders');

beforeEach(function () {
    $this->buyer = User::factory()->create(['role' => Role::Buyer]);
    $this->maker = MakerProfile::factory()->approved()->create(['country_code' => 'UA']);
    $this->maker->forceFill(['cod_enabled' => true, 'delivery_domestic_minor' => 400])->save();
    $this->cup = Product::factory()->published()->create(['maker_profile_uuid' => $this->maker->uuid, 'price_amount_minor' => 2800]);
    $this->cup->variants()->first()->update(['stock' => 3]);
});

function placeOrder(object $test, string $method = 'online', int $qty = 2): string
{
    $test->actingAs($test->buyer)->postJson('/api/v1/cart/items', ['product_uuid' => $test->cup->uuid, 'quantity' => $qty])->assertCreated();

    return $test->postJson('/api/v1/checkout', [
        'payment_method' => $method,
        'delivery' => ['recipient_name' => 'Дарія', 'phone' => '+380501234567', 'country_code' => 'UA', 'city' => 'Львів', 'address' => 'вул. Городоцька, 1'],
    ])->assertCreated()->json('data.order_number');
}

test('online orders get a payment deadline; payment on delivery does not', function () {
    $this->travelTo(now()->startOfMinute());
    $number = placeOrder($this);
    $this->getJson("/api/v1/me/orders/{$number}")
        ->assertJsonPath('data.payment_due_at', now()->addHours(24)->toJSON())
        ->assertJsonPath('data.expired_at', null);

    $cod = placeOrder($this, 'cash_on_delivery', 1);
    $this->getJson("/api/v1/me/orders/{$cod}")->assertJsonPath('data.payment_due_at', null);
});

test('the quote tells the interface how long payment may take', function () {
    config(['orders.payment_timeout_hours' => 12]);
    $this->actingAs($this->buyer)->postJson('/api/v1/cart/items', ['product_uuid' => $this->cup->uuid]);
    $this->postJson('/api/v1/checkout/quote')->assertJsonPath('data.payment_timeout_hours', 12);
});

test('overdue unpaid orders are cancelled and give back stock and workshop seats', function () {
    $workshop = Workshop::factory()->published()->create(['maker_profile_uuid' => $this->maker->uuid, 'capacity' => 2]);
    $this->actingAs($this->buyer)->postJson('/api/v1/cart/items', ['workshop_uuid' => $workshop->uuid, 'quantity' => 2])->assertCreated();
    $number = placeOrder($this);
    expect($this->cup->variants()->first()->stock)->toBe(1)
        ->and(WorkshopBooking::query()->where('status', 'pending')->sum('seats'))->toBe(2);

    // Not yet due: nothing happens
    $this->travel(23)->hours();
    Artisan::call('orders:expire-unpaid');
    expect(Order::query()->where('order_number', $number)->first()->status->value)->toBe('pending_payment');

    $this->travel(2)->hours();
    Artisan::call('orders:expire-unpaid');
    expect(Artisan::output())->toContain('Cancelled 1 unpaid order(s).');

    $this->getJson("/api/v1/me/orders/{$number}", ['Accept-Language' => 'uk'])
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.groups.0.cancel_reason', 'Не оплачено протягом 24 годин')
        ->assertJsonPath('data.expired_at', fn ($v) => $v !== null);
    expect($this->cup->variants()->first()->stock)->toBe(3)
        ->and(WorkshopBooking::query()->where('status', 'cancelled')->sum('seats'))->toBe(2);

    // Running again changes nothing
    Artisan::call('orders:expire-unpaid');
    expect(Artisan::output())->toContain('Cancelled 0 unpaid order(s).');
    expect($this->cup->variants()->first()->stock)->toBe(3);
});

test('paid and cash-on-delivery orders are never expired', function () {
    $paid = placeOrder($this, 'online', 1);
    $this->postJson("/api/v1/me/orders/{$paid}/test-payment")->assertOk();
    $cod = placeOrder($this, 'cash_on_delivery', 1);

    $this->travel(3)->days();
    Artisan::call('orders:expire-unpaid');

    $this->getJson("/api/v1/me/orders/{$paid}")->assertJsonPath('data.status', 'processing')->assertJsonPath('data.is_paid', true);
    $this->getJson("/api/v1/me/orders/{$cod}")->assertJsonPath('data.status', 'processing');
});

test('paying after the deadline is refused and cancels the order', function () {
    $number = placeOrder($this);
    $this->travel(25)->hours();

    $this->postJson("/api/v1/me/orders/{$number}/test-payment", [], ['Accept-Language' => 'uk'])
        ->assertStatus(409)
        ->assertJsonPath('message', 'Замовлення не оплатили протягом 24 годин, і його скасовано. Оформіть його ще раз, якщо товари досі потрібні.');

    $this->getJson("/api/v1/me/orders/{$number}")->assertJsonPath('data.status', 'cancelled');
    expect($this->cup->variants()->first()->stock)->toBe(3);
});

test('the deadline is fixed at checkout even if the setting changes later', function () {
    $number = placeOrder($this);
    config(['orders.payment_timeout_hours' => 1]);
    $this->travel(2)->hours();

    Artisan::call('orders:expire-unpaid');
    $this->getJson("/api/v1/me/orders/{$number}")->assertJsonPath('data.status', 'pending_payment');
});

test('expiry and payment reminders run every five minutes from the scheduler', function () {
    Artisan::call('schedule:list');
    // Columns are padded to the widest schedule, so any whitespace between the fields
    expect(Artisan::output())
        ->toMatch('#\*/5\s+\*\s+\*\s+\*\s+\*\s+php artisan orders:expire-unpaid#')
        ->toMatch('#\*/5\s+\*\s+\*\s+\*\s+\*\s+php artisan orders:remind-unpaid#');
});
