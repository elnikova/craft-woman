import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import PriceTag from '@/components/ui/PriceTag.vue';
import { useCurrencyStore } from '@/stores/currency';

const plain = (s: string) => s.replace(/[  ]/g, ' ').replace(/\s+/g, ' ').trim();

function withRates(display: 'UAH' | 'EUR' | 'USD' | null, date: string | null = '2026-12-08') {
    const store = useCurrencyStore();
    store.rates = { base: 'UAH', rates: { UAH: 1, EUR: 48.5, USD: 41.5 }, date, source: 'NBU' };
    store.display = display;
}

describe('PriceTag', () => {
    it('shows the maker’s price when no currency is chosen', () => {
        withRates(null);
        const w = mount(PriceTag, { props: { amountMinor: 2850, currency: 'EUR' } });

        expect(plain(w.text())).toBe('28,50 EUR');
    });

    it('leads with the approximate amount and keeps the listed price underneath', () => {
        withRates('UAH');
        const w = mount(PriceTag, { props: { amountMinor: 2800, currency: 'EUR', from: true } });

        // Visually "≈ від 1 358 ₴" over "28 EUR"; screen readers hear words instead of the sign
        expect(plain(w.text())).toBe('≈ приблизно від 1 358 ₴, ціна майстра: 28 EUR');
        expect(w.attributes('title')).toBe('Приблизно, за курсом НБУ на 8 грудня. Оплата — у EUR.');
    });

    it('names the rate day as published, also west of UTC', () => {
        vi.stubEnv('TZ', 'America/New_York');
        try {
            withRates('UAH', '2026-12-08');
            const w = mount(PriceTag, { props: { amountMinor: 2800, currency: 'EUR' } });

            expect(w.attributes('title')).toContain('8 грудня');
        } finally {
            vi.unstubAllEnvs();
        }
    });

    it('keeps the charged amount first in the cart', () => {
        withRates('USD', null);
        const w = mount(PriceTag, { props: { amountMinor: 2800, currency: 'EUR', charged: true } });
        const [first, second] = w.findAll(':scope > span');

        expect(plain(first!.text())).toBe('28 EUR');
        expect(plain(second!.text())).toContain('33 USD');
        expect(w.attributes('title')).toBe('Приблизно, за орієнтовним курсом. Оплата — у EUR.');
    });

    it('does not convert a price that is already in the chosen currency', () => {
        withRates('EUR');
        expect(plain(mount(PriceTag, { props: { amountMinor: 2800, currency: 'EUR' } }).text())).toBe('28 EUR');
    });
});
