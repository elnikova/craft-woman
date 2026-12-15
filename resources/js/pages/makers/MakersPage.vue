<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { type LocationQueryRaw, useRoute, useRouter } from 'vue-router';
import BaseButton from '@/components/ui/BaseButton.vue';
import MakerProfileCard from '@/components/makers/MakerProfileCard.vue';
import OrnamentBand from '@/components/ornament/OrnamentBand.vue';
import { makersApi } from '@/api/makers';
import { toApiError } from '@/api/http';
import { INTL_LOCALE, currentLocale } from '@/i18n';
import type { MakerFilterOptions, MakerProfile, MakerQuery, MakerSort } from '@/types/maker';
import { plural } from '@/utils/format';

const { t } = useI18n();
const route = useRoute();
const router = useRouter();

const SORTS: MakerSort[] = ['newest', 'rating', 'name'];
const str = (v: unknown) => (typeof v === 'string' && v.trim() !== '' ? v.trim() : undefined);

/** Filters live in the URL: links can be shared and Back works */
const filters = computed<MakerQuery>(() => ({
    q: str(route.query.q),
    country: str(route.query.country)?.toUpperCase(),
    city: str(route.query.city),
    craft: str(route.query.craft),
    sort: SORTS.includes(route.query.sort as MakerSort) ? (route.query.sort as MakerSort) : 'newest',
}));
const hasFilters = computed(() => !!(filters.value.q || filters.value.country || filters.value.city || filters.value.craft));

const search = ref('');
const makers = ref<MakerProfile[]>([]);
const options = ref<MakerFilterOptions>({ countries: [], cities: [], crafts: [] });
const total = ref(0);
const page = ref(1);
const lastPage = ref(1);
const loading = ref(true);
const loadingMore = ref(false);
const error = ref('');
/** A failed "show more" keeps the list and offers the button again */
const moreError = ref('');

const countryName = (code: string) => {
    try {
        return new Intl.DisplayNames([INTL_LOCALE[currentLocale()]], { type: 'region' }).of(code) ?? code;
    } catch {
        return code;
    }
};
/** Cities of the chosen country only; the chosen city stays listed even if no one is left there */
const cities = computed(() => {
    const list = options.value.cities.filter((c) => !filters.value.country || c.country_code === filters.value.country);
    const city = filters.value.city;
    if (city && !list.some((c) => c.name.toLowerCase() === city.toLowerCase())) {
        list.push({ name: city, country_code: filters.value.country ?? null, count: 0 });
    }
    return list;
});

function setFilter(patch: Partial<MakerQuery>) {
    const query: LocationQueryRaw = { ...route.query, ...patch };
    // A city from another country makes no sense after switching the country
    if ('country' in patch) delete query.city;
    for (const k of Object.keys(query)) if (query[k] === undefined || query[k] === '' || (k === 'sort' && query[k] === 'newest')) delete query[k];
    void router.replace({ query });
}

function resetFilters() {
    void router.replace({ query: filters.value.sort === 'newest' ? {} : { sort: filters.value.sort } });
}

/** Only the latest request may update the page: a slow answer for old filters is dropped */
let requestId = 0;

async function load(reset = true) {
    const id = ++requestId;
    const next = reset ? 1 : page.value + 1;
    error.value = '';
    moreError.value = '';
    if (reset) loading.value = true;
    else loadingMore.value = true;
    try {
        const res = await makersApi.list({ ...filters.value, page: next, per_page: 12 });
        if (id !== requestId) return;
        // The page counts only once it has arrived, so a failed "show more" can simply be retried
        page.value = next;
        makers.value = reset ? res.data : [...makers.value, ...res.data];
        total.value = res.meta.total;
        lastPage.value = res.meta.last_page;
        if (res.meta.filters) options.value = res.meta.filters;
    } catch (e) {
        if (id !== requestId) return;
        if (reset) error.value = toApiError(e).message;
        else moreError.value = toApiError(e).message;
    } finally {
        if (id === requestId) {
            loading.value = false;
            loadingMore.value = false;
        }
    }
}

function loadMore() {
    void load(false);
}

watch(
    () => route.query,
    () => {
        search.value = filters.value.q ?? '';
        void load();
    },
);

onMounted(() => {
    search.value = filters.value.q ?? '';
    void load();
});

const selectClass =
    'h-11 w-full rounded-control border-[1.5px] border-line-strong bg-white px-3 text-[15px] text-ink focus:border-plum focus:outline-none disabled:bg-lavender-50 disabled:text-ink-muted';
</script>

<template>
    <section class="tx-linen bg-lavender-100">
        <div class="mx-auto max-w-[1280px] px-6 pt-10 pb-12 md:px-8">
            <h1 class="font-flair m-0 text-[44px] leading-tight font-bold tracking-[-0.02em] text-plum md:text-[56px]">{{ t('makers.title') }}</h1>
            <p class="mt-3 mb-0 max-w-[600px] text-lg text-ink-soft">{{ t('makers.lead') }}</p>

            <form role="search" class="mt-8 flex max-w-[640px] flex-wrap gap-2" @submit.prevent="setFilter({ q: search.trim() || undefined })">
                <label for="makers-q" class="sr-only">{{ t('makers.searchLabel') }}</label>
                <input
                    id="makers-q"
                    v-model="search"
                    type="search"
                    :placeholder="t('makers.searchPlaceholder')"
                    class="h-[52px] min-w-0 flex-[1_1_280px] rounded-control border-[1.5px] border-lavender-200 bg-white px-4 text-base text-ink focus:border-plum focus:outline-none"
                />
                <BaseButton type="submit" size="lg">{{ t('makers.search') }}</BaseButton>
            </form>
        </div>
        <OrnamentBand start="tree" />
    </section>

    <section class="mx-auto max-w-[1280px] px-6 py-12 md:px-8">
        <!-- Filters apply at once; each is a labelled select, so it works with a keyboard and screen readers -->
        <div role="group" :aria-label="t('makers.filters')" class="grid grid-cols-1 items-end gap-4 sm:grid-cols-2 lg:grid-cols-[repeat(4,minmax(0,220px))_auto]">
            <div class="flex flex-col gap-1.5">
                <label for="makers-country" class="text-[15px] font-semibold text-ink">{{ t('makers.country') }}</label>
                <select id="makers-country" :value="filters.country ?? ''" :class="selectClass" @change="setFilter({ country: ($event.target as HTMLSelectElement).value || undefined })">
                    <option value="">{{ t('makers.anyCountry') }}</option>
                    <option v-for="c in options.countries" :key="c.code" :value="c.code">{{ t('makers.option', { name: countryName(c.code), count: c.count }) }}</option>
                </select>
            </div>
            <div class="flex flex-col gap-1.5">
                <label for="makers-city" class="text-[15px] font-semibold text-ink">{{ t('makers.city') }}</label>
                <select id="makers-city" :value="filters.city ?? ''" :class="selectClass" :disabled="cities.length === 0" @change="setFilter({ city: ($event.target as HTMLSelectElement).value || undefined })">
                    <option value="">{{ t('makers.anyCity') }}</option>
                    <option v-for="c in cities" :key="`${c.country_code}:${c.name}`" :value="c.name">{{ c.count ? t('makers.option', { name: c.name, count: c.count }) : c.name }}</option>
                </select>
            </div>
            <div class="flex flex-col gap-1.5">
                <label for="makers-craft" class="text-[15px] font-semibold text-ink">{{ t('makers.craft') }}</label>
                <select id="makers-craft" :value="filters.craft ?? ''" :class="selectClass" @change="setFilter({ craft: ($event.target as HTMLSelectElement).value || undefined })">
                    <option value="">{{ t('makers.anyCraft') }}</option>
                    <option v-for="c in options.crafts" :key="c.slug" :value="c.slug">{{ t('makers.option', { name: c.name, count: c.count }) }}</option>
                </select>
            </div>
            <div class="flex flex-col gap-1.5">
                <label for="makers-sort" class="text-[15px] font-semibold text-ink">{{ t('makers.sort') }}</label>
                <select id="makers-sort" :value="filters.sort" :class="selectClass" @change="setFilter({ sort: ($event.target as HTMLSelectElement).value as MakerSort })">
                    <option value="newest">{{ t('makers.sortNewest') }}</option>
                    <option value="rating">{{ t('makers.sortRating') }}</option>
                    <option value="name">{{ t('makers.sortName') }}</option>
                </select>
            </div>
            <div v-if="hasFilters">
                <BaseButton variant="ghost" @click="resetFilters">{{ t('makers.resetFilters') }}</BaseButton>
            </div>
        </div>

        <div class="mt-10" aria-live="polite" :aria-busy="loading">
            <!-- Loading -->
            <div v-if="loading" class="grid grid-cols-[repeat(auto-fill,minmax(240px,1fr))] gap-6" :aria-label="t('common.loading')">
                <div v-for="i in 8" :key="i" class="flex animate-pulse flex-col gap-3">
                    <div class="aspect-[4/5] rounded-card bg-lavender-50" />
                    <div class="h-5 w-2/3 rounded bg-lavender-50" />
                    <div class="h-4 w-1/3 rounded bg-lavender-50" />
                </div>
            </div>

            <!-- Error -->
            <div v-else-if="error" role="alert" class="flex flex-col items-start gap-4 rounded-card border border-kalyna/30 bg-kalyna/5 p-6">
                <p class="m-0 text-kalyna">{{ error }}</p>
                <BaseButton variant="secondary" @click="load()">{{ t('common.retry') }}</BaseButton>
            </div>

            <!-- Empty -->
            <div v-else-if="makers.length === 0" class="flex flex-col items-start gap-4">
                <h2 class="font-flair m-0 text-2xl font-bold text-plum">
                    {{ filters.q ? t('makers.noResults', { query: filters.q }) : hasFilters ? t('makers.noMatches') : t('makers.emptyTitle') }}
                </h2>
                <p class="m-0 text-ink-muted">{{ hasFilters ? t('makers.noResultsHint') : t('makers.emptyHint') }}</p>
                <BaseButton v-if="hasFilters" variant="secondary" @click="router.replace({ query: {} })">{{ t('makers.resetFilters') }}</BaseButton>
                <BaseButton v-else :to="{ name: 'register', query: { role: 'master' } }">{{ t('makers.openStudio') }}</BaseButton>
            </div>

            <!-- List -->
            <template v-else>
                <p class="mt-0 mb-8 text-ink-muted">{{ plural(total, 'makers') }}</p>
                <div class="grid grid-cols-[repeat(auto-fill,minmax(240px,1fr))] gap-x-6 gap-y-10">
                    <MakerProfileCard v-for="maker in makers" :key="maker.uuid" :maker="maker" />
                </div>
                <div v-if="page < lastPage" class="mt-12 flex flex-col items-center gap-3">
                    <p v-if="moreError" role="alert" class="m-0 text-kalyna">{{ moreError }}</p>
                    <BaseButton variant="secondary" :loading="loadingMore" @click="loadMore">{{ moreError ? t('common.retry') : t('common.showMore') }}</BaseButton>
                </div>
            </template>
        </div>
    </section>
</template>
