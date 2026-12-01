<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import BaseButton from '@/components/ui/BaseButton.vue';
import PostCard from '@/components/community/PostCard.vue';
import { communityApi } from '@/api/community';
import { toApiError } from '@/api/http';
import { useAuthStore } from '@/stores/auth';
import type { Post } from '@/types/community';

const { t } = useI18n();
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();

/** The tab lives in the URL (?feed=following) so it survives a reload and can be shared */
const following = computed(() => route.query.feed === 'following' && auth.isAuthenticated);
const posts = ref<Post[]>([]);
const page = ref(1);
const lastPage = ref(1);
const loading = ref(true);
const loadingMore = ref(false);
const error = ref('');

async function load(more = false) {
    if (more) loadingMore.value = true;
    else loading.value = true;
    error.value = '';
    try {
        const res = await communityApi.feed({ page: more ? page.value + 1 : 1, feed: following.value ? 'following' : undefined });
        posts.value = more ? [...posts.value, ...res.data] : res.data;
        page.value = res.meta.current_page;
        lastPage.value = res.meta.last_page;
    } catch (e) {
        error.value = toApiError(e).message;
    } finally {
        loading.value = false;
        loadingMore.value = false;
    }
}

function setTab(value: boolean) {
    router.replace({ query: value ? { feed: 'following' } : {} });
}

watch(following, () => load(), { immediate: true });
</script>

<template>
    <div class="mx-auto max-w-[760px] px-6 py-12 md:px-8">
        <h1 class="font-flair m-0 text-[44px] leading-tight font-bold tracking-[-0.02em] text-plum md:text-[56px]">{{ t('community.title') }}</h1>
        <p class="mt-3 mb-0 text-lg text-ink-soft">{{ t('community.lead') }}</p>

        <div v-if="auth.isAuthenticated" class="mt-8 flex gap-2" role="group" :aria-label="t('community.feedLabel')">
            <button
                v-for="opt in [false, true]"
                :key="String(opt)"
                type="button"
                class="h-10 rounded-full px-4 text-[15px] font-semibold"
                :class="following === opt ? 'bg-plum text-white' : 'bg-lavender-50 text-plum hover:bg-lavender-100'"
                :aria-pressed="following === opt"
                @click="setTab(opt)"
            >{{ opt ? t('community.feedFollowing') : t('community.feedAll') }}</button>
        </div>

        <div v-if="loading" class="mt-8 space-y-6" aria-busy="true" :aria-label="t('common.loading')">
            <div v-for="i in 2" :key="i" class="h-64 animate-pulse rounded-[20px] bg-lavender-50" />
        </div>
        <div v-else-if="error" role="alert" class="mt-8 flex flex-col items-start gap-4">
            <p class="m-0 text-kalyna">{{ error }}</p>
            <BaseButton variant="secondary" @click="load()">{{ t('common.retry') }}</BaseButton>
        </div>
        <div v-else-if="posts.length === 0" class="mt-10 flex flex-col items-start gap-4">
            <p class="m-0 text-lg text-ink-muted">{{ following ? t('community.emptyFollowing') : t('community.empty') }}</p>
            <BaseButton v-if="following" :to="{ name: 'makers' }">{{ t('community.findMakers') }}</BaseButton>
        </div>
        <template v-else>
            <div class="mt-8 flex flex-col gap-6">
                <PostCard v-for="p in posts" :key="p.uuid" :post="p" />
            </div>
            <div v-if="page < lastPage" class="mt-8">
                <BaseButton variant="secondary" :loading="loadingMore" @click="load(true)">{{ t('community.more') }}</BaseButton>
            </div>
        </template>
    </div>
</template>
