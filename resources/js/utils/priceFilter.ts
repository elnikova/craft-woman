import type { LocationQuery } from 'vue-router';
import type { Currency, PriceQuery } from '@/types/product';

const CURRENCIES: Currency[] = ['EUR', 'USD', 'UAH'];
/** Whole units with up to two decimals ("." or ","); the range itself is checked against PRICE_LIMITS */
const AMOUNT = /^\d{1,7}([.,]\d{1,2})?$/;

/**
 * The one format check for a price bound, shared by the filter form and readPrice, so what can be
 * submitted is exactly what survives a reload. Returns the amount with "." as the decimal point,
 * or undefined when it is not a plain price (hex, exponent, sign, "1.", three decimals…).
 */
export function parseAmount(v: unknown): string | undefined {
    return typeof v === 'string' && AMOUNT.test(v) ? v.replace(',', '.') : undefined;
}

/**
 * Allowed "from" and "to" amounts, in whole units of the range's currency (inclusive).
 * Mirrors App\Support\PriceFilter::LIMITS on the backend: keep both in step.
 */
export const PRICE_LIMITS: Readonly<Record<Currency, { min: number; max: number }>> = {
    EUR: { min: 1, max: 1000 },
    USD: { min: 1, max: 1000 },
    UAH: { min: 1, max: 50000 },
};

/** Whether an amount (whole units, "." as the decimal point) is inside the limits of its currency */
export function inPriceLimits(amount: string | number, currency: Currency): boolean {
    const n = Number(amount);
    const { min, max } = PRICE_LIMITS[currency];
    return Number.isFinite(n) && n >= min && n <= max;
}

/** The price part of a catalog URL (?currency=EUR&price_min=10&price_max=40[&convert=1]); invalid values are dropped */
export function readPrice(query: LocationQuery): PriceQuery {
    const currency = CURRENCIES.includes(query.currency as Currency) ? (query.currency as Currency) : undefined;
    // A range without a currency means nothing to the API
    if (!currency) return {};
    const amount = (v: unknown) => {
        const value = parseAmount(v);
        // The API refuses amounts outside the limits, so such a bound is dropped like any other invalid one
        return value !== undefined && inPriceLimits(value, currency) ? value : undefined;
    };
    const out: PriceQuery = { currency, price_min: amount(query.price_min), price_max: amount(query.price_max) };
    if (query.convert === '1') out.convert = '1';
    return out;
}

/** URL query keys for a price filter, ready to merge into route.query */
export function priceQuery(p: PriceQuery): Record<string, string | undefined> {
    return { currency: p.currency, price_min: p.price_min || undefined, price_max: p.price_max || undefined, convert: p.convert };
}

export const hasPrice = (p: PriceQuery) => !!p.currency;
