<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '@/components/ui/BaseButton.vue';
import MakerAvatar from '@/components/makers/MakerAvatar.vue';
import { communityApi } from '@/api/community';
import { toApiError } from '@/api/http';
import type { PostMaker } from '@/types/community';

const { t } = useI18n();
const makers = ref<PostMaker[]>([]);
const loading = ref(true);
const error = ref('');
const busy = ref<string | null>(null);

async function load() {
    loading.value = true;
    error.value = '';
    try {
        makers.value = await communityApi.following();
    } catch (e) {
        error.value = toApiError(e).message;
    } finally {
        loading.value = false;
    }
}

async function unfollow(m: PostMaker) {
    busy.value = m.uuid;
    try {
        await communityApi.unfollow(m.slug);
        makers.value = makers.value.filter((x) => x.uuid !== m.uuid);
    } catch (e) {
        error.value = toApiError(e).message;
    } finally {
        busy.value = null;
    }
}

onMounted(load);
</script>

<template>
    <div class="max-w-[820px]">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <h1 class="font-flair m-0 text-[40px] leading-tight font-bold tracking-[-0.015em] text-plum">{{ t('following.title') }}</h1>
            <BaseButton v-if="makers.length" variant="secondary" :to="{ name: 'community', query: { feed: 'following' } }">{{ t('following.feed') }}</BaseButton>
        </div>

        <div v-if="loading" class="mt-8 space-y-3" aria-busy="true" :aria-label="t('common.loading')">
            <div v-for="i in 3" :key="i" class="h-20 animate-pulse rounded-card bg-lavender-50" />
        </div>
        <p v-else-if="error" role="alert" class="mt-8 mb-0 text-kalyna">{{ error }}</p>
        <div v-else-if="makers.length === 0" class="mt-10 flex flex-col items-start gap-4">
            <p class="m-0 text-lg text-ink-muted">{{ t('following.empty') }}</p>
            <BaseButton :to="{ name: 'makers' }">{{ t('following.browse') }}</BaseButton>
        </div>
        <ul v-else class="mt-8 mb-0 flex list-none flex-col gap-3 p-0">
            <li v-for="m in makers" :key="m.uuid" class="flex items-center gap-4 rounded-card border border-line p-4">
                <MakerAvatar :uuid="m.uuid" :name="m.display_name" :src="m.avatar_url" shape="circle" class="w-14 shrink-0" />
                <div class="min-w-0 flex-1">
                    <RouterLink :to="{ name: 'maker', params: { slug: m.slug } }" class="font-semibold text-plum">{{ m.display_name }}</RouterLink>
                    <div v-if="m.city" class="text-sm text-ink-muted">{{ m.city }}</div>
                </div>
                <BaseButton variant="ghost" :loading="busy === m.uuid" @click="unfollow(m)">{{ t('following.unfollow') }}</BaseButton>
            </li>
        </ul>
    </div>
</template>
