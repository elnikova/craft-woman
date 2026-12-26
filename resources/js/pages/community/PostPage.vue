<script setup lang="ts">
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '@/components/ui/BaseButton.vue';
import PostCard from '@/components/community/PostCard.vue';
import PostComments from '@/components/community/PostComments.vue';
import { communityApi } from '@/api/community';
import { toApiError } from '@/api/http';
import type { Post } from '@/types/community';

const props = defineProps<{ uuid: string }>();
const { t } = useI18n();

const post = ref<Post | null>(null);
const loading = ref(true);
const notFound = ref(false);
const error = ref('');

async function load() {
    loading.value = true;
    notFound.value = false;
    error.value = '';
    try {
        post.value = await communityApi.post(props.uuid);
        if (post.value.maker) document.title = `${post.value.maker.display_name} — ${t('community.title')} — Craft Woman`;
    } catch (e) {
        const err = toApiError(e);
        if (err.status === 404) notFound.value = true;
        else error.value = err.message;
    } finally {
        loading.value = false;
    }
}

watch(() => props.uuid, load, { immediate: true });
</script>

<template>
    <div class="mx-auto max-w-[760px] px-6 py-12 md:px-8">
        <RouterLink :to="{ name: 'community' }" class="text-[15px] text-plum">{{ t('community.back') }}</RouterLink>

        <div v-if="loading" class="mt-6 h-80 animate-pulse rounded-[20px] bg-lavender-50" aria-busy="true" :aria-label="t('common.loading')" />
        <div v-else-if="notFound" class="mt-6 flex flex-col items-start gap-4">
            <h1 class="font-flair m-0 text-4xl font-bold text-plum">{{ t('community.notFound') }}</h1>
            <BaseButton :to="{ name: 'community' }">{{ t('community.title') }}</BaseButton>
        </div>
        <div v-else-if="error" role="alert" class="mt-6 flex flex-col items-start gap-4">
            <p class="m-0 text-kalyna">{{ error }}</p>
            <BaseButton variant="secondary" @click="load">{{ t('common.retry') }}</BaseButton>
        </div>
        <template v-else-if="post">
            <h1 class="sr-only">{{ t('community.postBy', { maker: post.maker?.display_name ?? '' }) }}</h1>
            <PostCard :post="post" full class="mt-6" />
            <PostComments :post-uuid="post.uuid" class="mt-10" @count="post.comments_count += $event" />
        </template>
    </div>
</template>
