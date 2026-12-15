import type { LocationQuery } from 'vue-router';
import type { Currency, PriceQuery } from '@/types/product';

const CURRENCIES: Currency[] = ['EUR', 'USD', 'UAH'];
const AMOUNT = /^\d{1,7}([.,]\d{1,2})?$/;

/** The price part of a catalog URL (?currency=EUR&price_min=10&price_max=40[&convert=1]); invalid values are dropped */
export function readPrice(query: LocationQuery): PriceQuery {
    const currency = CURRENCIES.includes(query.currency as Currency) ? (query.currency as Currency) : undefined;
    const amount = (v: unknown) => (typeof v === 'string' && AMOUNT.test(v) ? v.replace(',', '.') : undefined);
    const out: PriceQuery = { currency, price_min: amount(query.price_min), price_max: amount(query.price_max) };
    if (query.convert === '1') out.convert = '1';
    // A range without a currency means nothing to the API
    if (!out.currency) return {};
    return out;
}

/** URL query keys for a price filter, ready to merge into route.query */
export function priceQuery(p: PriceQuery): Record<string, string | undefined> {
    return { currency: p.currency, price_min: p.price_min || undefined, price_max: p.price_max || undefined, convert: p.convert };
}

export const hasPrice = (p: PriceQuery) => !!p.currency;
