<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import BaseButton from '@/components/ui/BaseButton.vue';
import CourseCard from '@/components/courses/CourseCard.vue';
import ProductCard from '@/components/products/ProductCard.vue';
import WorkshopRow from '@/components/workshops/WorkshopRow.vue';
import { favoritesApi, type FavoriteKind } from '@/api/favorites';
import { toApiError } from '@/api/http';
import { useFavoritesStore } from '@/stores/favorites';
import type { CourseCard as Course } from '@/types/course';
import type { Product } from '@/types/product';
import type { WorkshopCard } from '@/types/workshop';

// Un-hearted items stay on the page until reload, so an accidental removal is easy to undo
const { t } = useI18n();
const route = useRoute();
const router = useRouter();
const store = useFavoritesStore();

const TABS: FavoriteKind[] = ['product', 'course', 'workshop'];
const CATALOG = { product: 'catalog', course: 'courses', workshop: 'workshops' } as const;

/** The tab lives in the URL (?tab=course) so it survives reloads and back navigation */
const tab = computed<FavoriteKind>(() => (TABS.includes(route.query.tab as FavoriteKind) ? (route.query.tab as FavoriteKind) : 'product'));

const products = ref<Product[]>([]);
const courses = ref<Course[]>([]);
const workshops = ref<WorkshopCard[]>([]);
const page = ref(1);
const lastPage = ref(1);
const loading = ref(true);
const error = ref('');

const count = computed(() => (tab.value === 'product' ? products.value.length : tab.value === 'course' ? courses.value.length : workshops.value.length));

async function load(p = 1) {
    loading.value = true;
    error.value = '';
    try {
        if (tab.value === 'product') {
            const res = await favoritesApi.list(p);
            products.value = p === 1 ? res.data : [...products.value, ...res.data];
            page.value = res.meta.current_page;
            lastPage.value = res.meta.last_page;
        } else if (tab.value === 'course') {
            const res = await favoritesApi.courses(p);
            courses.value = p === 1 ? res.data : [...courses.value, ...res.data];
            page.value = res.meta.current_page;
            lastPage.value = res.meta.last_page;
        } else {
            const res = await favoritesApi.workshops(p);
            workshops.value = p === 1 ? res.data : [...workshops.value, ...res.data];
            page.value = res.meta.current_page;
            lastPage.value = res.meta.last_page;
        }
    } catch (e) {
        error.value = toApiError(e).message;
    } finally {
        loading.value = false;
    }
}

function select(kind: FavoriteKind) {
    router.replace({ query: kind === 'product' ? {} : { tab: kind } });
}

watch(tab, () => load(), { immediate: true });
</script>

<template>
    <div class="max-w-[1080px]">
        <h1 class="font-flair m-0 text-[40px] leading-tight font-bold tracking-[-0.015em] text-plum">{{ t('favorites.title') }}</h1>

        <div role="tablist" :aria-label="t('favorites.kinds')" class="mt-8 flex flex-wrap gap-2">
            <button
                v-for="k in TABS"
                :id="`fav-tab-${k}`"
                :key="k"
                type="button"
                role="tab"
                aria-controls="fav-panel"
                :aria-selected="tab === k"
                class="h-11 rounded-full border px-[18px] text-[15px]"
                :class="tab === k ? 'border-plum bg-plum text-white' : 'border-line-strong bg-white text-ink hover:border-plum'"
                @click="select(k)"
            >
                {{ t(`favorites.tabs.${k}`) }}<span v-if="store.countOf(k)" class="ml-1.5 opacity-80">{{ store.countOf(k) }}</span>
            </button>
        </div>

        <div id="fav-panel" role="tabpanel" :aria-labelledby="`fav-tab-${tab}`">
            <div v-if="loading && count === 0" class="mt-8 grid grid-cols-2 gap-6 md:grid-cols-3" aria-busy="true" :aria-label="t('common.loading')">
                <div v-for="i in 6" :key="i" class="aspect-square animate-pulse rounded-card bg-lavender-50" />
            </div>

            <div v-else-if="error" role="alert" class="mt-8 flex flex-col items-start gap-4 rounded-card border border-kalyna/30 bg-kalyna/5 p-6">
                <p class="m-0 text-kalyna">{{ error }}</p>
                <BaseButton variant="secondary" @click="load()">{{ t('common.retry') }}</BaseButton>
            </div>

            <div v-else-if="count === 0" class="mt-10 flex flex-col items-start gap-4">
                <p class="m-0 text-lg text-ink-muted">{{ t(`favorites.empty.${tab}`) }}</p>
                <BaseButton :to="{ name: CATALOG[tab] }">{{ t(`favorites.browse.${tab}`) }}</BaseButton>
            </div>

            <template v-else>
                <div v-if="tab === 'product'" class="mt-8 grid grid-cols-2 gap-x-6 gap-y-10 md:grid-cols-3">
                    <ProductCard v-for="p in products" :key="p.uuid" :product="p" />
                </div>
                <div v-else-if="tab === 'course'" class="mt-8 grid grid-cols-[repeat(auto-fill,minmax(min(300px,100%),1fr))] gap-6">
                    <CourseCard v-for="c in courses" :key="c.uuid" :course="c" />
                </div>
                <ul v-else class="mt-6 mb-0 list-none border-t border-line p-0">
                    <WorkshopRow v-for="w in workshops" :key="w.uuid" :workshop="w" />
                </ul>
                <BaseButton v-if="page < lastPage" variant="secondary" class="mt-8" :loading="loading" @click="load(page + 1)">{{ t('common.showMore') }}</BaseButton>
            </template>
        </div>
    </div>
</template>
