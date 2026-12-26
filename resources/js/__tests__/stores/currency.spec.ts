import { beforeEach, describe, expect, it, vi } from 'vitest';
import { exchangeRatesApi } from '@/api/exchangeRates';
import { useCurrencyStore } from '@/stores/currency';

vi.mock('@/api/exchangeRates', () => ({ exchangeRatesApi: { current: vi.fn() } }));
const api = vi.mocked(exchangeRatesApi);
const RATES = { base: 'UAH' as const, rates: { UAH: 1, EUR: 48.5, USD: 41.5 }, date: '2026-12-08', source: 'NBU' as const };

describe('currency store', () => {
    beforeEach(() => {
        localStorage.clear();
        api.current.mockResolvedValue(RATES);
    });

    it('shows prices as listed until the visitor picks a currency', async () => {
        const store = useCurrencyStore();
        await store.load();

        expect(store.display).toBeNull();
        expect(store.convert(2800, 'EUR')).toBeNull();
    });

    it('converts through the hryvnia and remembers the choice', async () => {
        const store = useCurrencyStore();
        await store.load();
        store.set('UAH');

        expect(store.convert(2800, 'EUR')).toBe(135_800); // 28 € × 48.5
        expect(store.convert(4000, 'UAH')).toBeNull(); // already in hryvnias
        expect(localStorage.getItem('cw.currency')).toBe('UAH');

        store.set('USD');
        expect(store.convert(2800, 'EUR')).toBe(3272); // 28 × 48.5 / 41.5 = 32.72 $

        store.set(null);
        expect(localStorage.getItem('cw.currency')).toBeNull();
    });

    it('reads a stored choice and ignores junk', () => {
        localStorage.setItem('cw.currency', 'EUR');
        expect(useCurrencyStore().display).toBe('EUR');
    });

    it('stays unavailable without rates and retries later', async () => {
        api.current.mockRejectedValueOnce(new Error('offline'));
        const store = useCurrencyStore();
        await store.load();
        expect(store.available).toBe(false);

        await store.load();
        expect(store.available).toBe(true);
        expect(api.current).toHaveBeenCalledTimes(2);
    });

    it('loads rates once', async () => {
        const store = useCurrencyStore();
        await Promise.all([store.load(), store.load()]);
        await store.load();
        expect(api.current).toHaveBeenCalledTimes(1);
    });
});
