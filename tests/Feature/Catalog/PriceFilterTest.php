<?php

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
