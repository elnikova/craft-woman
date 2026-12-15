import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import MakersPage from '@/pages/makers/MakersPage.vue';
import { makersApi } from '@/api/makers';
import { flush, makeRouter } from '../helpers';

vi.mock('@/api/makers', () => ({ makersApi: { list: vi.fn() } }));
const api = vi.mocked(makersApi);

const filters = {
    countries: [
        { code: 'UA', count: 4 },
        { code: 'PL', count: 1 },
    ],
    cities: [
        { name: 'Варшава', country_code: 'PL', count: 1 },
        { name: 'Київ', country_code: 'UA', count: 1 },
        { name: 'Львів', country_code: 'UA', count: 2 },
    ],
    crafts: [{ slug: 'keramika', name: 'Кераміка', count: 1 }],
};

async function mountPage(path = '/makers') {
    const router = makeRouter(path);
    await router.isReady();
    const wrapper = mount(MakersPage, { global: { plugins: [router], stubs: { MakerProfileCard: true, OrnamentBand: true } } });
    await flush();

    return { wrapper, router };
}

const optionTexts = (w: Awaited<ReturnType<typeof mountPage>>['wrapper'], id: string) => w.findAll(`#${id} option`).map((o) => o.text());

describe('MakersPage filters', () => {
    beforeEach(() => {
        api.list.mockResolvedValue({ data: [], meta: { current_page: 1, last_page: 1, per_page: 12, total: 0, filters } } as never);
    });

    it('lists countries by name, cities and crafts with counts', async () => {
        const { wrapper } = await mountPage();

        expect(optionTexts(wrapper, 'makers-country')).toEqual(['Усі країни', 'Україна (4)', 'Польща (1)']);
        expect(optionTexts(wrapper, 'makers-city')).toEqual(['Усі міста', 'Варшава (1)', 'Київ (1)', 'Львів (2)']);
        expect(optionTexts(wrapper, 'makers-craft')).toEqual(['Усі ремесла', 'Кераміка (1)']);
    });

    it('narrows cities to the chosen country and sends the filters to the API', async () => {
        const { wrapper } = await mountPage('/makers?country=UA&city=Львів&craft=keramika&sort=rating');

        expect(optionTexts(wrapper, 'makers-city')).toEqual(['Усі міста', 'Київ (1)', 'Львів (2)']);
        expect(api.list).toHaveBeenLastCalledWith(expect.objectContaining({ country: 'UA', city: 'Львів', craft: 'keramika', sort: 'rating' }));
    });

    it('drops the city when the country changes', async () => {
        const { wrapper, router } = await mountPage('/makers?country=UA&city=Львів&q=глина');
        await wrapper.find('#makers-country').setValue('PL');
        await flush();

        expect(router.currentRoute.value.query).toEqual({ country: 'PL', q: 'глина' });
    });

    it('searches on submit and explains an empty result', async () => {
        const { wrapper, router } = await mountPage();
        await wrapper.find('#makers-q').setValue('  кераміка ');
        await wrapper.find('form').trigger('submit');
        await flush();

        expect(router.currentRoute.value.query).toEqual({ q: 'кераміка' });
        expect(wrapper.text()).toContain('За запитом «кераміка» нікого не знайшлося');

        await wrapper.findAll('button').find((b) => b.text() === 'Скинути фільтри')!.trigger('click');
        await flush();
        expect(router.currentRoute.value.query).toEqual({});
    });
});
