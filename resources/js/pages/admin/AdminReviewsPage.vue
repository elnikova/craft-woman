<script setup lang="ts">
import { nextTick, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseTextarea from '@/components/ui/BaseTextarea.vue';
import RatingStars from '@/components/reviews/RatingStars.vue';
import { reviewsApi } from '@/api/reviews';
import { toApiError } from '@/api/http';
import type { Review } from '@/types/review';
import { INTL_LOCALE, currentLocale } from '@/i18n';

type Tab = 'published' | 'hidden';
const TABS: Tab[] = ['published', 'hidden'];
const ROUTES = { product: 'product', course: 'course', workshop: 'workshop' } as const;

const { t } = useI18n();
const tab = ref<Tab>('published');
const items = ref<Review[]>([]);
const page = ref(1);
const lastPage = ref(1);
const loading = ref(true);
const error = ref('');
const flash = ref('');
const hideFor = ref<string | null>(null);
const reason = ref<string | null>('');
const reasonError = ref('');
const busy = ref<string | null>(null);

const date = (iso: string) => new Intl.DateTimeFormat(INTL_LOCALE[currentLocale()], { day: 'numeric', month: 'short', year: 'numeric' }).format(new Date(iso));

async function load(more = false) {
    if (!more) loading.value = true;
    error.value = '';
    try {
        const res = await reviewsApi.admin({ status: tab.value, page: more ? page.value + 1 : 1 });
        items.value = more ? [...items.value, ...res.data] : res.data;
        page.value = res.meta.current_page;
        lastPage.value = res.meta.last_page;
    } catch (e) {
        error.value = toApiError(e).message;
    } finally {
        loading.value = false;
    }
}

async function openHide(r: Review) {
    hideFor.value = r.uuid;
    reason.value = '';
    reasonError.value = '';
    await nextTick();
    document.getElementById(`hide-${r.uuid}`)?.querySelector('textarea')?.focus();
}

async function hide(r: Review) {
    if ((reason.value?.trim().length ?? 0) < 5) {
        reasonError.value = t('moderation.reasonTooShort');
        return;
    }
    busy.value = r.uuid;
    try {
        await reviewsApi.hide(r.uuid, reason.value!.trim());
        items.value = items.value.filter((x) => x.uuid !== r.uuid);
        hideFor.value = null;
        flash.value = t('moderation.reviewHidden');
    } catch (e) {
        const err = toApiError(e);
        reasonError.value = err.fields.reason ?? err.message;
    } finally {
        busy.value = null;
    }
}

async function restore(r: Review) {
    busy.value = r.uuid;
    try {
        await reviewsApi.restore(r.uuid);
        items.value = items.value.filter((x) => x.uuid !== r.uuid);
        flash.value = t('moderation.reviewRestored');
    } catch (e) {
        flash.value = toApiError(e).message;
    } finally {
        busy.value = null;
    }
}

watch(tab, () => {
    flash.value = '';
    hideFor.value = null;
    load();
}, { immediate: true });
</script>

<template>
    <div class="max-w-[1080px]">
        <h1 class="font-flair m-0 text-[40px] leading-tight font-bold tracking-[-0.015em] text-plum">{{ t('moderation.reviewsTitle') }}</h1>

        <div role="tablist" :aria-label="t('moderation.status')" class="mt-8 flex flex-wrap gap-2">
            <button
                v-for="k in TABS"
                :key="k"
                type="button"
                role="tab"
                :aria-selected="tab === k"
                class="h-11 rounded-full border px-[18px] text-[15px]"
                :class="tab === k ? 'border-plum bg-plum text-white' : 'border-line-strong bg-white text-ink hover:border-plum'"
                @click="tab = k"
            >{{ t(`moderation.tabs.${k}`) }}</button>
        </div>

        <p v-if="flash" role="status" class="mt-6 mb-0 rounded-[10px] bg-lavender-50 px-4 py-3 text-[15px] text-plum">{{ flash }}</p>

        <div v-if="loading" class="mt-8 space-y-4" aria-busy="true" :aria-label="t('common.loading')">
            <div v-for="i in 3" :key="i" class="h-28 animate-pulse rounded-card bg-lavender-50" />
        </div>
        <div v-else-if="error" role="alert" class="mt-8 flex flex-col items-start gap-4 rounded-card border border-kalyna/30 bg-kalyna/5 p-6">
            <p class="m-0 text-kalyna">{{ error }}</p>
            <BaseButton variant="secondary" @click="load()">{{ t('common.retry') }}</BaseButton>
        </div>
        <p v-else-if="items.length === 0" class="mt-10 text-lg text-ink-muted">{{ t(`moderation.empty.${tab}`) }}</p>

        <ul v-else class="mt-8 mb-0 flex list-none flex-col gap-4 p-0">
            <li v-for="r in items" :key="r.uuid" class="rounded-card border border-line p-5">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="min-w-0 flex-[1_1_420px]">
                        <RouterLink v-if="r.target" :to="{ name: ROUTES[r.target.type], params: { slug: r.target.slug }, hash: '#reviews' }" class="font-semibold text-plum">{{ r.target.name }}</RouterLink>
                        <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-[15px]">
                            <span class="text-ink">{{ r.author.name }}</span>
                            <RatingStars :value="r.rating" :size="16" />
                            <time :datetime="r.created_at" class="text-ink-muted">{{ date(r.created_at) }}</time>
                        </div>
                        <p v-if="r.body" class="mt-2 mb-0 whitespace-pre-line text-ink">{{ r.body }}</p>
                        <p v-if="r.reply" class="mt-2 mb-0 text-[15px] text-ink-soft"><span class="font-semibold">{{ t('moderation.makerReply') }}</span> {{ r.reply }}</p>
                        <p v-if="r.hidden" class="mt-2 mb-0 text-[15px] text-ink-muted"><span class="font-semibold">{{ t('moderation.hiddenBecause') }}</span> {{ r.hidden.reason }}</p>
                    </div>
                    <BaseButton v-if="tab === 'published'" variant="secondary" @click="openHide(r)">{{ t('moderation.hide') }}</BaseButton>
                    <BaseButton v-else variant="secondary" :loading="busy === r.uuid" @click="restore(r)">{{ t('moderation.restore') }}</BaseButton>
                </div>
                <form v-if="hideFor === r.uuid" :id="`hide-${r.uuid}`" class="mt-5 flex flex-col gap-3 border-t border-line pt-5" @submit.prevent="hide(r)" @keydown.esc="hideFor = null">
                    <BaseTextarea v-model="reason" :label="t('moderation.reason')" :hint="t('moderation.reasonHintReview')" :rows="2" :maxlength="500" :error="reasonError" required />
                    <div class="flex flex-wrap gap-2">
                        <BaseButton type="submit" :loading="busy === r.uuid">{{ t('moderation.hide') }}</BaseButton>
                        <BaseButton variant="ghost" @click="hideFor = null">{{ t('common.cancel') }}</BaseButton>
                    </div>
                </form>
            </li>
        </ul>
        <div v-if="!loading && page < lastPage" class="mt-6">
            <BaseButton variant="secondary" @click="load(true)">{{ t('moderation.more') }}</BaseButton>
        </div>
    </div>
</template>
