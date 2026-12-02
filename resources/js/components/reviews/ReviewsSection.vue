<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute } from 'vue-router';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseTextarea from '@/components/ui/BaseTextarea.vue';
import RatingStars from './RatingStars.vue';
import StarInput from './StarInput.vue';
import { reviewsApi } from '@/api/reviews';
import { toApiError } from '@/api/http';
import { useAuthStore } from '@/stores/auth';
import type { Review, ReviewPage, ReviewTargetType } from '@/types/review';
import { formatRating, plural } from '@/utils/format';
import { INTL_LOCALE, currentLocale } from '@/i18n';

const props = defineProps<{ type: ReviewTargetType; uuid: string }>();
const emit = defineEmits<{ changed: [] }>();
const { t } = useI18n();
const auth = useAuthStore();
const route = useRoute();

const page = ref<ReviewPage | null>(null);
const items = ref<Review[]>([]);
const loading = ref(true);
const loadingMore = ref(false);
const error = ref('');

const editing = ref(false);
const form = ref({ rating: 0, body: '' as string | null });
const saving = ref(false);
const formError = ref('');
const ratingError = ref('');

const summary = computed(() => page.value?.meta.summary);
const mine = computed(() => page.value?.meta.mine ?? null);
const canWrite = computed(() => page.value?.meta.can_review ?? false);
const others = computed(() => items.value.filter((r) => !r.is_mine));

const dateFmt = () => new Intl.DateTimeFormat(INTL_LOCALE[currentLocale()], { day: 'numeric', month: 'long', year: 'numeric' });
const date = (iso: string) => dateFmt().format(new Date(iso));

async function load(more = false) {
    if (more) loadingMore.value = true;
    else loading.value = true;
    error.value = '';
    try {
        const res = await reviewsApi.forTarget(props.type, props.uuid, more && page.value ? page.value.meta.current_page + 1 : 1);
        page.value = res;
        items.value = more ? [...items.value, ...res.data] : res.data;
    } catch (e) {
        error.value = toApiError(e).message;
    } finally {
        loading.value = false;
        loadingMore.value = false;
    }
}

function startEdit() {
    form.value = { rating: mine.value?.rating ?? 0, body: mine.value?.body ?? '' };
    formError.value = '';
    ratingError.value = '';
    editing.value = true;
}

async function save() {
    ratingError.value = form.value.rating ? '' : t('reviews.pickRating');
    if (ratingError.value) return;
    saving.value = true;
    formError.value = '';
    try {
        await reviewsApi.save(props.type, props.uuid, form.value.rating, form.value.body?.trim() || null);
        editing.value = false;
        await load();
        emit('changed');
    } catch (e) {
        formError.value = toApiError(e).message;
    } finally {
        saving.value = false;
    }
}

async function remove() {
    if (!mine.value || !window.confirm(t('reviews.confirmDelete'))) return;
    try {
        await reviewsApi.remove(mine.value.uuid);
        await load();
        emit('changed');
    } catch (e) {
        formError.value = toApiError(e).message;
    }
}

watch(
    () => [props.type, props.uuid, auth.user?.uuid],
    async () => {
        await load();
        // Links like …#reviews arrive before the section has content to scroll to
        if (route.hash === '#reviews') {
            await nextTick();
            document.getElementById('reviews')?.scrollIntoView({ behavior: 'smooth' });
        }
    },
    { immediate: true },
);
</script>

<template>
    <section id="reviews" aria-labelledby="reviews-title" class="scroll-mt-24">
        <h2 id="reviews-title" class="font-flair m-0 text-3xl font-bold text-plum">{{ t('reviews.title') }}</h2>

        <div v-if="loading" class="mt-6 h-32 animate-pulse rounded-card bg-lavender-50" aria-busy="true" :aria-label="t('common.loading')" />
        <div v-else-if="error" role="alert" class="mt-6 flex flex-col items-start gap-3">
            <p class="m-0 text-kalyna">{{ error }}</p>
            <BaseButton variant="secondary" @click="load()">{{ t('common.retry') }}</BaseButton>
        </div>

        <div v-else class="mt-6 grid gap-10 lg:grid-cols-[280px_minmax(0,1fr)]">
            <!-- Summary -->
            <div>
                <template v-if="summary && summary.count > 0 && summary.average !== null">
                    <div class="flex items-baseline gap-3">
                        <span class="font-flair text-[56px] leading-none font-bold text-plum">{{ formatRating(summary.average) }}</span>
                        <span class="text-ink-muted">{{ t('reviews.outOf5') }}</span>
                    </div>
                    <RatingStars :value="summary.average" :size="20" class="mt-2" />
                    <p class="mt-2 mb-0 text-ink-muted">{{ plural(summary.count, 'reviews') }}</p>
                    <dl class="mt-5 mb-0 flex flex-col gap-1.5">
                        <div v-for="star in [5, 4, 3, 2, 1]" :key="star" class="flex items-center gap-3 text-sm">
                            <dt class="w-12 text-ink-soft">{{ t('reviews.nStars', { n: star }) }}</dt>
                            <dd class="m-0 flex flex-1 items-center gap-3">
                                <span class="h-2 flex-1 overflow-hidden rounded-full bg-lavender-100" aria-hidden="true">
                                    <span class="block h-full rounded-full bg-plum" :style="{ width: `${((summary.distribution[star] ?? 0) / summary.count) * 100}%` }" />
                                </span>
                                <span class="w-6 text-right text-ink-muted">{{ summary.distribution[star] ?? 0 }}</span>
                            </dd>
                        </div>
                    </dl>
                </template>
                <p v-else class="m-0 text-ink-muted">{{ t('reviews.none') }}</p>
            </div>

            <div class="flex flex-col gap-6">
                <!-- The visitor's own review, or the form -->
                <div v-if="editing" class="rounded-card border border-line-strong bg-white p-5">
                    <form class="flex flex-col gap-4" novalidate @submit.prevent="save">
                        <StarInput v-model="form.rating" :legend="t('reviews.yourRating')" :error="ratingError" />
                        <BaseTextarea v-model="form.body" :label="t('reviews.yourText')" :hint="t('reviews.textHint')" :maxlength="2000" :rows="4" />
                        <p v-if="formError" role="alert" class="m-0 text-kalyna">{{ formError }}</p>
                        <div class="flex flex-wrap gap-3">
                            <BaseButton type="submit" :loading="saving">{{ mine ? t('reviews.saveChanges') : t('reviews.publish') }}</BaseButton>
                            <BaseButton variant="ghost" @click="editing = false">{{ t('common.cancel') }}</BaseButton>
                        </div>
                    </form>
                </div>

                <article v-else-if="mine" class="rounded-card border border-lavender-200 bg-lavender-50 p-5">
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="font-semibold text-plum">{{ t('reviews.yours') }}</span>
                        <RatingStars :value="mine.rating" />
                    </div>
                    <p v-if="mine.hidden" class="mt-3 mb-0 rounded-[10px] bg-notice-bg px-4 py-3 text-notice-ink">{{ t('reviews.hiddenNotice', { reason: mine.hidden.reason }) }}</p>
                    <p v-if="mine.body" class="mt-3 mb-0 whitespace-pre-line text-ink">{{ mine.body }}</p>
                    <div v-if="mine.reply" class="mt-4 border-l-2 border-lavender-300 pl-4">
                        <div class="text-sm font-semibold text-plum">{{ t('reviews.makerReply') }}</div>
                        <p class="mt-1 mb-0 whitespace-pre-line text-ink">{{ mine.reply }}</p>
                    </div>
                    <div v-if="!mine.hidden" class="mt-4 flex flex-wrap gap-3">
                        <BaseButton variant="secondary" @click="startEdit">{{ t('reviews.edit') }}</BaseButton>
                        <BaseButton variant="ghost" @click="remove">{{ t('reviews.delete') }}</BaseButton>
                    </div>
                    <p v-if="formError" role="alert" class="mt-3 mb-0 text-kalyna">{{ formError }}</p>
                </article>

                <div v-else-if="canWrite" class="flex flex-wrap items-center justify-between gap-4 rounded-card bg-lavender-50 p-5">
                    <p class="m-0 text-ink">{{ t('reviews.invite') }}</p>
                    <BaseButton @click="startEdit">{{ t('reviews.write') }}</BaseButton>
                </div>

                <p v-else-if="!auth.isAuthenticated" class="m-0 text-[15px] text-ink-muted">
                    <RouterLink :to="{ name: 'login', query: { redirect: `${route.fullPath.split('#')[0]}#reviews` } }" class="font-semibold text-plum">{{ t('reviews.signIn') }}</RouterLink>
                    {{ t('reviews.signInRest') }}
                </p>
                <p v-else class="m-0 text-[15px] text-ink-muted">{{ t(`reviews.eligibility.${type}`) }}</p>

                <!-- Everyone else's reviews -->
                <ul v-if="others.length" class="m-0 flex list-none flex-col gap-6 p-0">
                    <li v-for="r in others" :key="r.uuid" class="border-b border-line pb-6 last:border-b-0">
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                            <span class="font-semibold text-ink">{{ r.author.name }}</span>
                            <RatingStars :value="r.rating" :size="16" />
                            <time :datetime="r.created_at" class="text-sm text-ink-muted">{{ date(r.created_at) }}</time>
                            <span v-if="r.edited_at" class="text-sm text-ink-muted">· {{ t('reviews.edited') }}</span>
                        </div>
                        <p v-if="r.body" class="mt-2 mb-0 max-w-[68ch] whitespace-pre-line text-ink">{{ r.body }}</p>
                        <div v-if="r.reply" class="mt-3 max-w-[64ch] border-l-2 border-lavender-300 pl-4">
                            <div class="text-sm font-semibold text-plum">{{ t('reviews.makerReply') }}</div>
                            <p class="mt-1 mb-0 whitespace-pre-line text-ink">{{ r.reply }}</p>
                        </div>
                    </li>
                </ul>

                <div v-if="page && page.meta.current_page < page.meta.last_page">
                    <BaseButton variant="secondary" :loading="loadingMore" @click="load(true)">{{ t('reviews.more') }}</BaseButton>
                </div>
            </div>
        </div>
    </section>
</template>
