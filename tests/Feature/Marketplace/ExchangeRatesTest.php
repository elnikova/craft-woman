<?php

use Illuminate\Support\Facades\Http;
use Modules\Marketplace\Application\Services\ExchangeRateService;

function nbu(array $rows, int $status = 200): void
{
    Http::fake([ExchangeRateService::SOURCE_URL => Http::response($rows, $status)]);
}

test('downloads NBU rates and serves them against the hryvnia', function () {
    nbu([
        ['r030' => 840, 'txt' => 'Долар США', 'rate' => 41.7312, 'cc' => 'USD', 'exchangedate' => '08.12.2026'],
        ['r030' => 978, 'txt' => 'Євро', 'rate' => 48.6105, 'cc' => 'EUR', 'exchangedate' => '08.12.2026'],
        ['r030' => 985, 'txt' => 'Злотий', 'rate' => 11.4, 'cc' => 'PLN', 'exchangedate' => '08.12.2026'],
    ]);

    $this->artisan('rates:update')->assertSuccessful();

    $this->getJson('/api/v1/exchange-rates')
        ->assertOk()
        ->assertHeader('Cache-Control', 'max-age=3600, public')
        ->assertExactJson(['data' => [
            'base' => 'UAH',
            'rates' => ['UAH' => 1, 'USD' => 41.7312, 'EUR' => 48.6105],
            'date' => '2026-12-08',
            'source' => 'NBU',
        ]]);
});

test('keeps the stored rates when the bank fails or a currency is missing', function () {
    Http::fake([ExchangeRateService::SOURCE_URL => Http::sequence()
        ->push([['cc' => 'USD', 'rate' => 41.5, 'exchangedate' => '07.12.2026'], ['cc' => 'EUR', 'rate' => 48.5, 'exchangedate' => '07.12.2026']])
        ->push([['cc' => 'USD', 'rate' => 42.0, 'exchangedate' => '08.12.2026']]) // no EUR
        ->whenEmpty(Http::response([], 503))]);

    $this->artisan('rates:update')->assertSuccessful();
    $this->artisan('rates:update')->assertFailed();
    $this->artisan('rates:update')->assertFailed();

    $this->getJson('/api/v1/exchange-rates')->assertJsonPath('data.rates.USD', 41.5)->assertJsonPath('data.date', '2026-12-07');
});

test('reports no rates until they are loaded, without letting browsers cache that', function () {
    $this->getJson('/api/v1/exchange-rates')->assertOk()->assertExactJson(['data' => null])->assertHeader('Cache-Control', 'no-store, private');
});

test('stores rates without a date when the bank sends one in an unexpected format', function () {
    nbu([
        ['cc' => 'USD', 'rate' => 41.5, 'exchangedate' => '2026-12-08'],
        ['cc' => 'EUR', 'rate' => 48.5],
    ]);

    $this->artisan('rates:update')->assertSuccessful();

    $this->getJson('/api/v1/exchange-rates')->assertJsonPath('data.rates.USD', 41.5)->assertJsonPath('data.date', null);
});
