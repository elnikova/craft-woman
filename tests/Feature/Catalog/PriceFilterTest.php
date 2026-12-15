<?php

use Illuminate\Support\Facades\DB;
use Modules\Education\Infrastructure\Persistence\Course;
use Modules\Identity\Infrastructure\Persistence\MakerProfile;
use Modules\Marketplace\Infrastructure\Persistence\Product;
use Modules\Workshops\Infrastructure\Persistence\Workshop;

uses()->group('catalog');

beforeEach(function () {
    $this->maker = MakerProfile::factory()->approved()->create();
});

/** @param array<int, array{0: int, 1: string}> $prices minor units and currency */
function priced(string $kind, MakerProfile $maker, array $prices): array
{
    $factory = match ($kind) {
        'products' => Product::factory(),
        'courses' => Course::factory(),
        'workshops' => Workshop::factory(),
    };

    return array_map(fn ($p) => $factory->published()->create([
        'maker_profile_uuid' => $maker->uuid, 'price_amount_minor' => $p[0], 'currency' => $p[1],
    ])->uuid, $prices);
}

test('a price range keeps listings in its currency between the bounds', function (string $kind) {
    [$cheap, $mid, $dear, $hryvnia] = priced($kind, $this->maker, [[900, 'EUR'], [2500, 'EUR'], [12000, 'EUR'], [2500, 'UAH']]);

    $res = $this->getJson("/api/v1/{$kind}?currency=EUR&price_min=10&price_max=25")->assertOk();
    expect(collect($res->json('data'))->pluck('uuid')->all())->toBe([$mid]);

    // Bounds are inclusive and may be decimals; one bound is enough
    $this->getJson("/api/v1/{$kind}?currency=EUR&price_min=9")->assertJsonCount(3, 'data');
    $this->getJson("/api/v1/{$kind}?currency=EUR&price_max=9.00")->assertJsonCount(1, 'data')->assertJsonPath('data.0.uuid', $cheap);
    // Currency alone narrows to that currency
    $this->getJson("/api/v1/{$kind}?currency=UAH")->assertJsonCount(1, 'data')->assertJsonPath('data.0.uuid', $hryvnia);

    // Ranges ignore the price filter itself: most common currency first
    $res->assertJsonPath('meta.price_ranges', [
        ['currency' => 'EUR', 'count' => 3, 'min_amount_minor' => 900, 'max_amount_minor' => 12000],
        ['currency' => 'UAH', 'count' => 1, 'min_amount_minor' => 2500, 'max_amount_minor' => 2500],
    ]);
})->with(['products', 'courses', 'workshops']);

test('a range needs a currency and a sensible order', function () {
    $this->getJson('/api/v1/products?price_min=10', ['Accept-Language' => 'uk'])
        ->assertStatus(422)->assertJsonPath('errors.currency.0', 'Заповніть поле «валюта».');
    $this->getJson('/api/v1/products?currency=EUR&price_min=50&price_max=10', ['Accept-Language' => 'uk'])
        ->assertStatus(422)->assertJsonValidationErrors('price_max');
    $this->getJson('/api/v1/products?currency=GBP')->assertStatus(422);
});

test('price ranges follow the other filters', function () {
    $other = MakerProfile::factory()->approved()->create();
    priced('products', $this->maker, [[1000, 'EUR']]);
    priced('products', $other, [[5000, 'USD']]);

    $this->getJson("/api/v1/products?maker={$other->slug}")
        ->assertJsonPath('meta.price_ranges', [['currency' => 'USD', 'count' => 1, 'min_amount_minor' => 5000, 'max_amount_minor' => 5000]]);
});

test('a converted range finds listings in every currency at the official rates', function (string $kind) {
    // 1 EUR = 50 UAH, 1 USD = 40 UAH
    DB::table('exchange_rates')->insert([
        ['currency' => 'EUR', 'uah_per_unit' => 50, 'rate_date' => '2026-12-15', 'created_at' => now(), 'updated_at' => now()],
        ['currency' => 'USD', 'uah_per_unit' => 40, 'rate_date' => '2026-12-15', 'created_at' => now(), 'updated_at' => now()],
    ]);
    // ≈ 1000 ₴, 1250 ₴, 2000 ₴, 900 ₴
    [$eur20, $eur25, $usd50, $uah900] = priced($kind, $this->maker, [[2000, 'EUR'], [2500, 'EUR'], [5000, 'USD'], [90000, 'UAH']]);

    $found = fn (string $q) => collect($this->getJson("/api/v1/{$kind}?{$q}")->assertOk()->json('data'))->pluck('uuid')->sort()->values()->all();

    expect($found('currency=UAH&price_min=950&price_max=2000&convert=1'))->toBe(collect([$eur20, $eur25, $usd50])->sort()->values()->all())
        // Bounds are inclusive after conversion too: 20 EUR is exactly 1000 UAH
        ->and($found('currency=UAH&price_max=1000&convert=1'))->toBe(collect([$eur20, $uah900])->sort()->values()->all())
        // Without convert the range stays in hryvnias only
        ->and($found('currency=UAH&price_min=950&price_max=2000'))->toBe([]);
})->with(['products', 'courses', 'workshops']);

test('a converted range falls back to the listing currency when no rates are loaded', function () {
    [$eur] = priced('products', $this->maker, [[2000, 'EUR'], [90000, 'UAH']]);

    $this->getJson('/api/v1/products?currency=EUR&price_max=30&convert=1')->assertJsonCount(1, 'data')->assertJsonPath('data.0.uuid', $eur);
});
