<?php

use App\Support\PriceFilter;

uses()->group('catalog');

test('converted bounds round outwards', function () {
    expect(PriceFilter::convertedBounds(1000.0, 2000.0, 0.333))->toBe(['min' => 333, 'max' => 666]);
});

test('a converted max above the price column is dropped', function () {
    expect(PriceFilter::convertedBounds(100.0, 100000.0, 1_000_000.0))->toBe(['min' => 100_000_000, 'max' => null]);
});

test('a converted min above the price column matches nothing', function () {
    expect(PriceFilter::convertedBounds(100000.0, null, 1_000_000.0))->toBeNull();
});

test('the price column limit itself is still a valid bound', function () {
    expect(PriceFilter::convertedBounds((float) PriceFilter::MAX_COLUMN_VALUE, (float) PriceFilter::MAX_COLUMN_VALUE, 1.0))
        ->toBe(['min' => PriceFilter::MAX_COLUMN_VALUE, 'max' => PriceFilter::MAX_COLUMN_VALUE]);
});

test('the per-currency limits are the agreed ones', function () {
    expect(PriceFilter::LIMITS)->toBe(['EUR' => [1, 1000], 'USD' => [1, 1000], 'UAH' => [1, 50000]]);
});
