<?php

namespace App\Contracts;

/**
 * Official exchange rates for approximate prices, shared by every catalog (products, courses,
 * workshops). Implemented by Marketplace (ExchangeRateService); display and filtering only,
 * never for money that is charged.
 */
interface ExchangeRates
{
    /**
     * Hryvnias per unit of each supported currency (UAH itself is 1), or null when no rates were loaded.
     *
     * @return array<string, float>|null
     */
    public function uahPerUnit(): ?array;
}
