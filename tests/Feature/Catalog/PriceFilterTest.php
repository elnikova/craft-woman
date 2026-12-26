<?php

use App\Contracts\ExchangeRates;
use App\Support\PriceFilter;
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

/** 1 EUR = 50 UAH, 1 USD = 40 UAH */
function loadRates(): void
{
    DB::table('exchange_rates')->insert([
        ['currency' => 'EUR', 'uah_per_unit' => 50, 'rate_date' => '2026-12-15', 'created_at' => now(), 'updated_at' => now()],
        ['currency' => 'USD', 'uah_per_unit' => 40, 'rate_date' => '2026-12-15', 'created_at' => now(), 'updated_at' => now()],
    ]);
}

test('the top of the euro range converts without errors', function (string $kind) {
    loadRates();
    [$eur] = priced($kind, $this->maker, [[100000, 'EUR']]);

    $this->getJson("/api/v1/{$kind}?currency=EUR&price_max=1000&convert=1")->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.uuid', $eur);
})->with(['products', 'courses', 'workshops']);

test('a euro bound above 1000 is refused with the allowed range', function () {
    $this->getJson('/api/v1/products?currency=EUR&price_max=1001&convert=1')
        ->assertStatus(422)->assertJsonPath('errors.price_max.0', 'The price must be between 1 and 1000 EUR.');
});

test('a euro bound below 1 is refused with the allowed range', function () {
    $this->getJson('/api/v1/products?currency=EUR&price_min=0', ['Accept-Language' => 'uk'])
        ->assertStatus(422)->assertJsonPath('errors.price_min.0', 'Ціна має бути від 1 до 1000 EUR.');
});

test('a hryvnia bound may go up to 50000', function () {
    loadRates();

    $this->getJson('/api/v1/products?currency=UAH&price_max=50000&convert=1')->assertOk();
});

test('a hryvnia bound above 50000 is refused', function () {
    $this->getJson('/api/v1/products?currency=UAH&price_max=50001')
        ->assertStatus(422)->assertJsonPath('errors.price_max.0', 'The price must be between 1 and 50000 UAH.');
});

test('a dollar bound may go up to 1000', function () {
    loadRates();

    $this->getJson('/api/v1/products?currency=USD&price_max=1000&convert=1')->assertOk();
});

test('a dollar bound above 1000 is refused', function () {
    $this->getJson('/api/v1/products?currency=USD&price_max=1001')
        ->assertStatus(422)->assertJsonValidationErrors('price_max');
});

test('converted bounds beyond the price column never reach the query', function () {
    // An absurd rate (1 EUR = 100 000 000 UAH): 1 EUR is 10^10 hryvnia kopecks, above int4
    app()->instance(ExchangeRates::class, new class implements ExchangeRates
    {
        public function uahPerUnit(): ?array
        {
            return ['UAH' => 1.0, 'EUR' => 100_000_000.0, 'USD' => 40.0];
        }
    });
    [$eur, $usd] = priced('products', $this->maker, [[50000, 'EUR'], [PriceFilter::MAX_COLUMN_VALUE, 'USD'], [90000, 'UAH']]);

    $bindings = [];
    DB::listen(function ($q) use (&$bindings) {
        if (str_contains($q->sql, 'price_amount_minor')) {
            array_push($bindings, ...array_filter($q->bindings, 'is_int'));
        }
    });

    $found = collect($this->getJson('/api/v1/products?currency=EUR&price_min=1&price_max=1000&convert=1')->assertOk()->json('data'))->pluck('uuid');

    // Hryvnias: even the lower bound is out of range, so none match; dollars: the upper bound is dropped
    expect($found->sort()->values()->all())->toBe(collect([$eur, $usd])->sort()->values()->all())
        ->and($bindings)->not->toBeEmpty()
        ->and(max($bindings))->toBeLessThanOrEqual(PriceFilter::MAX_COLUMN_VALUE);
});

test('a bound may have two decimals', function () {
    $this->getJson('/api/v1/products?currency=EUR&price_min=10.55')->assertOk();
});

test('a bound with three decimals is refused', function () {
    $this->getJson('/api/v1/products?currency=EUR&price_max=10.555')
        ->assertStatus(422)->assertJsonPath('errors.price_max', ['Enter the price as a number with at most two decimals (for example, 10.50).']);
});

test('a bound in exponent notation is refused', function () {
    $this->getJson('/api/v1/products?currency=EUR&price_min=1e3', ['Accept-Language' => 'uk'])
        ->assertStatus(422)->assertJsonPath('errors.price_min', ['Вкажіть ціну числом, не більше двох знаків після крапки (наприклад, 10.50).']);
});

test('a bound below 1 is refused even with decimals', function () {
    $this->getJson('/api/v1/products?currency=EUR&price_min=0.99')
        ->assertStatus(422)->assertJsonPath('errors.price_min', ['The price must be between 1 and 1000 EUR.']);
});

test('a negative bound gets only the format message', function () {
    $this->getJson('/api/v1/products?currency=EUR&price_min=-5')
        ->assertStatus(422)->assertJsonPath('errors.price_min', ['Enter the price as a number with at most two decimals (for example, 10.50).']);
});

test('a badly formatted bound above the range gets only the format message', function () {
    $this->getJson('/api/v1/products?currency=EUR&price_min=10&price_max=1000.001')
        ->assertStatus(422)->assertJsonPath('errors.price_max', ['Enter the price as a number with at most two decimals (for example, 10.50).']);
});

test('a badly formatted "to" below "from" gets only the format message', function () {
    $this->getJson('/api/v1/products?currency=EUR&price_min=10&price_max=0.001')
        ->assertStatus(422)->assertJsonPath('errors.price_max', ['Enter the price as a number with at most two decimals (for example, 10.50).']);
});

test('a well formatted bound out of range gets only the range message', function () {
    $this->getJson('/api/v1/products?currency=EUR&price_min=10&price_max=5000')
        ->assertStatus(422)->assertJsonPath('errors.price_max', ['The price must be between 1 and 1000 EUR.']);
});

test('a badly formatted "from" leaves "to" without a comparison message', function () {
    $this->getJson('/api/v1/products?currency=EUR&price_min=1e5&price_max=10')
        ->assertStatus(422)->assertJsonMissingValidationErrors('price_max')
        ->assertJsonPath('errors.price_min', ['Enter the price as a number with at most two decimals (for example, 10.50).']);
});
