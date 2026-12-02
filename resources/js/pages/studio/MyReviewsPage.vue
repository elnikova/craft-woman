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

const { t } = useI18n();
const unanswered = ref(true);
const items = ref<Review[]>([]);
const page = ref(1);
const lastPage = ref(1);
const loading = ref(true);
const error = ref('');

const replyFor = ref<string | null>(null);
const reply = ref<string | null>('');
const replyError = ref('');
const busy = ref(false);

const ROUTES = { product: 'product', course: 'course', workshop: 'workshop' } as const;
const date = (iso: string) => new Intl.DateTimeFormat(INTL_LOCALE[currentLocale()], { day: 'numeric', month: 'long', year: 'numeric' }).format(new Date(iso));

async function load(more = false) {
    if (!more) loading.value = true;
    error.value = '';
    try {
        const res = await reviewsApi.mine({ page: more ? page.value + 1 : 1, unanswered: unanswered.value });
        items.value = more ? [...items.value, ...res.data] : res.data;
        page.value = res.meta.current_page;
        lastPage.value = res.meta.last_page;
    } catch (e) {
        error.value = toApiError(e).message;
    } finally {
        loading.value = false;
    }
}

async function openReply(r: Review) {
    replyFor.value = r.uuid;
    reply.value = r.reply ?? '';
    replyError.value = '';
    await nextTick();
    document.getElementById(`reply-${r.uuid}`)?.querySelector('textarea')?.focus();
}

async function sendReply(r: Review) {
    if ((reply.value?.trim().length ?? 0) < 2) {
        replyError.value = t('studioReviews.replyTooShort');
        return;
    }
    busy.value = true;
    try {
        const updated = await reviewsApi.reply(r.uuid, reply.value!.trim());
        replyFor.value = null;
        items.value = unanswered.value ? items.value.filter((x) => x.uuid !== r.uuid) : items.value.map((x) => (x.uuid === r.uuid ? updated : x));
    } catch (e) {
        const err = toApiError(e);
        replyError.value = err.fields.reply ?? err.message;
    } finally {
        busy.value = false;
    }
}

async function deleteReply(r: Review) {
    if (!window.confirm(t('studioReviews.confirmDeleteReply'))) return;
    try {
        const updated = await reviewsApi.deleteReply(r.uuid);
        items.value = items.value.map((x) => (x.uuid === r.uuid ? updated : x));
    } catch (e) {
        error.value = toApiError(e).message;
    }
}

watch(unanswered, () => load(), { immediate: true });
</script>

<template>
    <div class="max-w-[960px]">
        <h1 class="font-flair m-0 text-[40px] leading-tight font-bold tracking-[-0.015em] text-plum">{{ t('studioReviews.title') }}</h1>
        <p class="mt-2 mb-0 max-w-[62ch] text-ink-muted">{{ t('studioReviews.lead') }}</p>

        <div role="tablist" :aria-label="t('studioReviews.filter')" class="mt-8 flex flex-wrap gap-2">
            <button
                v-for="opt in [true, false]"
                :key="String(opt)"
                type="button"
                role="tab"
                :aria-selected="unanswered === opt"
                class="h-11 rounded-full border px-[18px] text-[15px]"
                :class="unanswered === opt ? 'border-plum bg-plum text-white' : 'border-line-strong bg-white text-ink hover:border-plum'"
                @click="unanswered = opt"
            >{{ opt ? t('studioReviews.unanswered') : t('studioReviews.all') }}</button>
        </div>

        <div v-if="loading" class="mt-8 space-y-4" aria-busy="true" :aria-label="t('common.loading')">
            <div v-for="i in 3" :key="i" class="h-28 animate-pulse rounded-card bg-lavender-50" />
        </div>
        <div v-else-if="error" role="alert" class="mt-8 flex flex-col items-start gap-4 rounded-card border border-kalyna/30 bg-kalyna/5 p-6">
            <p class="m-0 text-kalyna">{{ error }}</p>
            <BaseButton variant="secondary" @click="load()">{{ t('common.retry') }}</BaseButton>
        </div>
        <p v-else-if="items.length === 0" class="mt-10 text-lg text-ink-muted">{{ unanswered ? t('studioReviews.emptyUnanswered') : t('studioReviews.empty') }}</p>

        <ul v-else class="mt-8 mb-0 flex list-none flex-col gap-4 p-0">
            <li v-for="r in items" :key="r.uuid" class="rounded-card border border-line p-5">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <RouterLink v-if="r.target" :to="{ name: ROUTES[r.target.type], params: { slug: r.target.slug }, hash: '#reviews' }" class="font-semibold text-plum">{{ r.target.name }}</RouterLink>
                    <span v-if="r.target" class="text-sm text-ink-muted">{{ t(`studioReviews.kind.${r.target.type}`) }}</span>
                </div>
                <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1">
                    <span class="font-semibold text-ink">{{ r.author.name }}</span>
                    <RatingStars :value="r.rating" :size="16" />
                    <time :datetime="r.created_at" class="text-sm text-ink-muted">{{ date(r.created_at) }}</time>
                </div>
                <p v-if="r.body" class="mt-2 mb-0 max-w-[68ch] whitespace-pre-line text-ink">{{ r.body }}</p>
                <p v-else class="mt-2 mb-0 text-ink-muted">{{ t('studioReviews.noText') }}</p>

                <div v-if="r.reply && replyFor !== r.uuid" class="mt-4 border-l-2 border-lavender-300 pl-4">
                    <div class="text-sm font-semibold text-plum">{{ t('studioReviews.yourReply') }}</div>
                    <p class="mt-1 mb-0 whitespace-pre-line text-ink">{{ r.reply }}</p>
                </div>

                <form v-if="replyFor === r.uuid" :id="`reply-${r.uuid}`" class="mt-4 flex flex-col gap-3" novalidate @submit.prevent="sendReply(r)" @keydown.esc="replyFor = null">
                    <BaseTextarea v-model="reply" :label="t('studioReviews.replyLabel')" :hint="t('studioReviews.replyHint')" :rows="3" :maxlength="2000" :error="replyError" />
                    <div class="flex flex-wrap gap-2">
                        <BaseButton type="submit" :loading="busy">{{ t('studioReviews.send') }}</BaseButton>
                        <BaseButton variant="ghost" @click="replyFor = null">{{ t('common.cancel') }}</BaseButton>
                    </div>
                </form>
                <div v-else class="mt-4 flex flex-wrap gap-2">
                    <BaseButton :variant="r.reply ? 'secondary' : 'primary'" @click="openReply(r)">{{ r.reply ? t('studioReviews.editReply') : t('studioReviews.reply') }}</BaseButton>
                    <BaseButton v-if="r.reply" variant="ghost" @click="deleteReply(r)">{{ t('studioReviews.deleteReply') }}</BaseButton>
                </div>
            </li>
        </ul>
        <div v-if="!loading && page < lastPage" class="mt-6">
            <BaseButton variant="secondary" @click="load(true)">{{ t('studioReviews.more') }}</BaseButton>
        </div>
    </div>
</template>
