import { http } from './http';
import type { Currency } from '@/types/product';

/** Mirrors ExchangeRateService::current(): hryvnias per unit of each currency */
export interface ExchangeRates {
    base: 'UAH';
    rates: Record<Currency, number>;
    /** null for rough seeded rates */
    date: string | null;
    source: 'NBU';
}

export const exchangeRatesApi = {
    current: () => http.get<{ data: ExchangeRates | null }>('/exchange-rates').then((r) => r.data.data),
};
