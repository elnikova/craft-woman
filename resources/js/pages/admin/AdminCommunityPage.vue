<script setup lang="ts">
import { nextTick, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseTextarea from '@/components/ui/BaseTextarea.vue';
import { communityApi } from '@/api/community';
import { toApiError } from '@/api/http';
import type { Post, PostComment } from '@/types/community';
import { timeAgo } from '@/utils/notification';

type Kind = 'posts' | 'comments';
type Status = 'visible' | 'hidden';

const { t } = useI18n();
const kind = ref<Kind>('posts');
const status = ref<Status>('visible');
const posts = ref<Post[]>([]);
const comments = ref<PostComment[]>([]);
const page = ref(1);
const lastPage = ref(1);
const loading = ref(true);
const error = ref('');
const flash = ref('');
const hideFor = ref<string | null>(null);
const reason = ref<string | null>('');
const reasonError = ref('');
const busy = ref<string | null>(null);

async function load(more = false) {
    if (!more) loading.value = true;
    error.value = '';
    const params = { status: status.value, page: more ? page.value + 1 : 1 };
    try {
        if (kind.value === 'posts') {
            const res = await communityApi.adminPosts(params);
            posts.value = more ? [...posts.value, ...res.data] : res.data;
            page.value = res.meta.current_page;
            lastPage.value = res.meta.last_page;
        } else {
            const res = await communityApi.adminComments(params);
            comments.value = more ? [...comments.value, ...res.data] : res.data;
            page.value = res.meta.current_page;
            lastPage.value = res.meta.last_page;
        }
    } catch (e) {
        error.value = toApiError(e).message;
    } finally {
        loading.value = false;
    }
}

function drop(uuid: string, message: string) {
    posts.value = posts.value.filter((p) => p.uuid !== uuid);
    comments.value = comments.value.filter((c) => c.uuid !== uuid);
    flash.value = message;
}

async function openHide(uuid: string) {
    hideFor.value = uuid;
    reason.value = '';
    reasonError.value = '';
    await nextTick();
    document.getElementById(`hide-${uuid}`)?.querySelector('textarea')?.focus();
}

async function hide(uuid: string) {
    if ((reason.value?.trim().length ?? 0) < 5) {
        reasonError.value = t('moderation.reasonTooShort');
        return;
    }
    busy.value = uuid;
    try {
        await (kind.value === 'posts' ? communityApi.hidePost(uuid, reason.value!.trim()) : communityApi.hideComment(uuid, reason.value!.trim()));
        hideFor.value = null;
        drop(uuid, kind.value === 'posts' ? t('moderation.postHidden') : t('moderation.commentHidden'));
    } catch (e) {
        const err = toApiError(e);
        reasonError.value = err.fields.reason ?? err.message;
    } finally {
        busy.value = null;
    }
}

async function restore(uuid: string) {
    busy.value = uuid;
    try {
        await (kind.value === 'posts' ? communityApi.restorePost(uuid) : communityApi.restoreComment(uuid));
        drop(uuid, t('moderation.restored'));
    } catch (e) {
        flash.value = toApiError(e).message;
    } finally {
        busy.value = null;
    }
}

watch([kind, status], () => {
    flash.value = '';
    hideFor.value = null;
    load();
}, { immediate: true });
</script>

<template>
    <div class="max-w-[1080px]">
        <h1 class="font-flair m-0 text-[40px] leading-tight font-bold tracking-[-0.015em] text-plum">{{ t('moderation.communityTitle') }}</h1>

        <div class="mt-8 flex flex-wrap items-center gap-6">
            <div role="tablist" :aria-label="t('moderation.what')" class="flex flex-wrap gap-2">
                <button
                    v-for="k in (['posts', 'comments'] as Kind[])"
                    :key="k"
                    type="button"
                    role="tab"
                    :aria-selected="kind === k"
                    class="h-11 rounded-full border px-[18px] text-[15px]"
                    :class="kind === k ? 'border-plum bg-plum text-white' : 'border-line-strong bg-white text-ink hover:border-plum'"
                    @click="kind = k"
                >{{ t(`moderation.kinds.${k}`) }}</button>
            </div>
            <div class="flex gap-2" role="group" :aria-label="t('moderation.status')">
                <button
                    v-for="s in (['visible', 'hidden'] as Status[])"
                    :key="s"
                    type="button"
                    class="h-9 rounded-full px-4 text-[14px] font-semibold"
                    :class="status === s ? 'bg-lavender-100 text-plum' : 'text-ink-soft hover:bg-lavender-50'"
                    :aria-pressed="status === s"
                    @click="status = s"
                >{{ t(`moderation.tabs.${s}`) }}</button>
            </div>
        </div>

        <p v-if="flash" role="status" class="mt-6 mb-0 rounded-[10px] bg-lavender-50 px-4 py-3 text-[15px] text-plum">{{ flash }}</p>

        <div v-if="loading" class="mt-8 space-y-4" aria-busy="true" :aria-label="t('common.loading')">
            <div v-for="i in 3" :key="i" class="h-28 animate-pulse rounded-card bg-lavender-50" />
        </div>
        <div v-else-if="error" role="alert" class="mt-8 flex flex-col items-start gap-4 rounded-card border border-kalyna/30 bg-kalyna/5 p-6">
            <p class="m-0 text-kalyna">{{ error }}</p>
            <BaseButton variant="secondary" @click="load()">{{ t('common.retry') }}</BaseButton>
        </div>
        <p v-else-if="(kind === 'posts' ? posts.length : comments.length) === 0" class="mt-10 text-lg text-ink-muted">{{ t(`moderation.empty.${status}`) }}</p>

        <ul v-else class="mt-8 mb-0 flex list-none flex-col gap-4 p-0">
            <template v-if="kind === 'posts'">
                <li v-for="p in posts" :key="p.uuid" class="rounded-card border border-line p-5">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div class="min-w-0 flex-[1_1_420px]">
                            <div class="flex flex-wrap items-center gap-x-3 text-[15px]">
                                <RouterLink v-if="p.maker" :to="{ name: 'maker', params: { slug: p.maker.slug } }" class="font-semibold text-plum">{{ p.maker.display_name }}</RouterLink>
                                <RouterLink :to="{ name: 'community-post', params: { uuid: p.uuid } }" class="text-ink-muted">{{ timeAgo(p.created_at) }}</RouterLink>
                                <span class="text-ink-muted">· {{ t('moderation.photos', { n: p.images.length }) }}</span>
                            </div>
                            <p class="mt-2 mb-0 line-clamp-4 whitespace-pre-line text-ink">{{ p.body }}</p>
                            <p v-if="p.link_url" class="mt-1 mb-0 text-sm break-all text-ink-muted">{{ p.link_url }}</p>
                            <p v-if="p.hidden" class="mt-2 mb-0 text-[15px] text-ink-muted"><span class="font-semibold">{{ t('moderation.hiddenBecause') }}</span> {{ p.hidden.reason }}</p>
                        </div>
                        <BaseButton v-if="status === 'visible'" variant="secondary" @click="openHide(p.uuid)">{{ t('moderation.hide') }}</BaseButton>
                        <BaseButton v-else variant="secondary" :loading="busy === p.uuid" @click="restore(p.uuid)">{{ t('moderation.restore') }}</BaseButton>
                    </div>
                    <form v-if="hideFor === p.uuid" :id="`hide-${p.uuid}`" class="mt-5 flex flex-col gap-3 border-t border-line pt-5" @submit.prevent="hide(p.uuid)" @keydown.esc="hideFor = null">
                        <BaseTextarea v-model="reason" :label="t('moderation.reason')" :hint="t('moderation.reasonHintPost')" :rows="2" :maxlength="500" :error="reasonError" required />
                        <div class="flex flex-wrap gap-2">
                            <BaseButton type="submit" :loading="busy === p.uuid">{{ t('moderation.hide') }}</BaseButton>
                            <BaseButton variant="ghost" @click="hideFor = null">{{ t('common.cancel') }}</BaseButton>
                        </div>
                    </form>
                </li>
            </template>
            <template v-else>
                <li v-for="c in comments" :key="c.uuid" class="rounded-card border border-line p-5">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div class="min-w-0 flex-[1_1_420px]">
                            <div class="text-[15px]">
                                <span class="font-semibold text-ink">{{ c.author.name }}</span>
                                <span class="text-ink-muted"> · {{ timeAgo(c.created_at) }}</span>
                            </div>
                            <p class="mt-2 mb-0 whitespace-pre-line text-ink">{{ c.body }}</p>
                            <p v-if="c.post" class="mt-2 mb-0 text-sm text-ink-muted">
                                {{ t('moderation.underPost') }}
                                <RouterLink :to="{ name: 'community-post', params: { uuid: c.post.uuid } }" class="text-plum">{{ c.post.excerpt }}</RouterLink>
                            </p>
                            <p v-if="c.hidden" class="mt-2 mb-0 text-[15px] text-ink-muted"><span class="font-semibold">{{ t('moderation.hiddenBecause') }}</span> {{ c.hidden.reason }}</p>
                        </div>
                        <BaseButton v-if="status === 'visible'" variant="secondary" @click="openHide(c.uuid)">{{ t('moderation.hide') }}</BaseButton>
                        <BaseButton v-else variant="secondary" :loading="busy === c.uuid" @click="restore(c.uuid)">{{ t('moderation.restore') }}</BaseButton>
                    </div>
                    <form v-if="hideFor === c.uuid" :id="`hide-${c.uuid}`" class="mt-5 flex flex-col gap-3 border-t border-line pt-5" @submit.prevent="hide(c.uuid)" @keydown.esc="hideFor = null">
                        <BaseTextarea v-model="reason" :label="t('moderation.reason')" :rows="2" :maxlength="500" :error="reasonError" required />
                        <div class="flex flex-wrap gap-2">
                            <BaseButton type="submit" :loading="busy === c.uuid">{{ t('moderation.hide') }}</BaseButton>
                            <BaseButton variant="ghost" @click="hideFor = null">{{ t('common.cancel') }}</BaseButton>
                        </div>
                    </form>
                </li>
            </template>
        </ul>
        <div v-if="!loading && page < lastPage" class="mt-6">
            <BaseButton variant="secondary" @click="load(true)">{{ t('moderation.more') }}</BaseButton>
        </div>
    </div>
</template>
