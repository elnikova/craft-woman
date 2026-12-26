import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import AppHeader from '@/components/layout/AppHeader.vue';
import { makeRouter } from '../helpers';

vi.mock('@/api/exchangeRates', () => ({
    exchangeRatesApi: { current: vi.fn().mockResolvedValue({ base: 'UAH', rates: { UAH: 1, EUR: 48.5, USD: 41.5 }, date: null, source: 'NBU' }) },
}));

async function mountAt(path: string) {
    const router = makeRouter(path);
    await router.isReady();
    const wrapper = mount(AppHeader, { global: { plugins: [router] } });
    const link = (label: string) => wrapper.findAll('#main-nav a').find((a) => a.text() === label)!;

    return { wrapper, link };
}

describe('AppHeader navigation', () => {
    it('marks the section list as the current page', async () => {
        const { link } = await mountAt('/makers');

        expect(link('Майстри').attributes('aria-current')).toBe('page');
        expect(link('Курси').attributes('aria-current')).toBeUndefined();
    });

    it('keeps the section marked on pages inside it', async () => {
        expect((await mountAt('/maker/luka')).link('Майстри').attributes('aria-current')).toBe('true');
        expect((await mountAt('/product/miska')).link('Товари').attributes('aria-current')).toBe('true');
        expect((await mountAt('/community-post/x/p1')).link('Спільнота').attributes('aria-current')).toBe('true');
    });

    it('marks nothing outside the sections', async () => {
        const { wrapper } = await mountAt('/cart');
        expect(wrapper.findAll('#main-nav [aria-current]')).toHaveLength(0);
    });

    it('offers the price currency once rates are loaded', async () => {
        const { wrapper } = await mountAt('/');
        await new Promise((r) => setTimeout(r));
        await wrapper.vm.$nextTick();

        const options = wrapper.findAll('select option').map((o) => o.text());
        expect(options).toEqual(['Як у майстра', '₴ UAH', '€ EUR', '$ USD']);
    });
});
