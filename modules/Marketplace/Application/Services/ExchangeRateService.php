<?php

namespace Modules\Marketplace\Application\Services;

use App\Contracts\ExchangeRates;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Marketplace\Domain\Currency;
use RuntimeException;

/**
 * Exchange rates for display only: "≈ 1 150 ₴" next to a price set in euros.
 * Source: the National Bank of Ukraine, which publishes every supported currency against the hryvnia.
 */
class ExchangeRateService implements ExchangeRates
{
    public const SOURCE_URL = 'https://bank.gov.ua/NBUStatService/v1/statdirectory/exchange?json';

    /**
     * Download today's official rates and store them.
     *
     * @return array<string, float> hryvnias per unit, keyed by currency code
     *
     * @throws RuntimeException when the bank is unreachable or a rate is missing; stored rates stay as they were
     */
    public function update(): array
    {
        $response = Http::timeout(10)->retry(2, 500, throw: false)->acceptJson()->get(self::SOURCE_URL);
        if (! $response->successful() || ! is_array($response->json())) {
            throw new RuntimeException("NBU rates unavailable (HTTP {$response->status()})");
        }

        $rows = collect($response->json())->keyBy('cc');
        $rates = [];
        foreach ($this->foreign() as $currency) {
            $row = $rows->get($currency->value);
            if (! is_array($row) || ! is_numeric($row['rate'] ?? null) || (float) $row['rate'] <= 0) {
                throw new RuntimeException("NBU has no rate for {$currency->value}");
            }
            $rates[$currency->value] = [
                'currency' => $currency->value,
                'uah_per_unit' => (float) $row['rate'],
                'rate_date' => $this->rateDate($row['exchangedate'] ?? null),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        DB::table('exchange_rates')->upsert(array_values($rates), ['currency'], ['uah_per_unit', 'rate_date', 'updated_at']);

        return array_map(fn ($r) => $r['uah_per_unit'], $rates);
    }

    /**
     * Stored rates for the SPA. Null when no rates were ever loaded: the switcher then hides itself.
     *
     * @return array{base: string, rates: array<string, float>, date: ?string, source: string}|null
     */
    public function current(): ?array
    {
        $rows = DB::table('exchange_rates')->whereIn('currency', array_map(fn ($c) => $c->value, $this->foreign()))->get();
        if ($rows->count() < count($this->foreign())) {
            return null;
        }

        return [
            'base' => Currency::UAH->value,
            'rates' => [Currency::UAH->value => 1.0, ...$rows->mapWithKeys(fn ($r) => [$r->currency => (float) $r->uah_per_unit])->all()],
            'date' => $rows->max('rate_date'),
            'source' => 'NBU',
        ];
    }

    public function uahPerUnit(): ?array
    {
        return $this->current()['rates'] ?? null;
    }

    /** "15.12.2026" as published by the bank; anything else is stored without a date rather than failing the update */
    private function rateDate(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        try {
            $date = CarbonImmutable::createFromFormat('!d.m.Y', $value);
        } catch (InvalidFormatException) {
            return null;
        }

        return $date && $date->format('d.m.Y') === $value ? $date->toDateString() : null;
    }

    /** @return list<Currency> */
    private function foreign(): array
    {
        $foreign = [];
        foreach (Currency::cases() as $currency) {
            if ($currency !== Currency::UAH) {
                $foreign[] = $currency;
            }
        }

        return $foreign;
    }
}
