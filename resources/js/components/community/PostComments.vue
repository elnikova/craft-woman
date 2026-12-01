<script setup lang="ts">
import { nextTick, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute } from 'vue-router';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseTextarea from '@/components/ui/BaseTextarea.vue';
import { communityApi } from '@/api/community';
import { toApiError } from '@/api/http';
import { useAuthStore } from '@/stores/auth';
import type { PostComment } from '@/types/community';
import { timeAgo } from '@/utils/notification';

const props = defineProps<{ postUuid: string }>();
const emit = defineEmits<{ count: [delta: number] }>();
const { t } = useI18n();
const auth = useAuthStore();
const route = useRoute();

const comments = ref<PostComment[]>([]);
const page = ref(1);
const lastPage = ref(1);
const loading = ref(true);
const body = ref<string | null>('');
const sending = ref(false);
const error = ref('');

async function load(more = false) {
    try {
        const res = await communityApi.comments(props.postUuid, more ? page.value + 1 : 1);
        comments.value = more ? [...comments.value, ...res.data] : res.data;
        page.value = res.meta.current_page;
        lastPage.value = res.meta.last_page;
    } catch (e) {
        error.value = toApiError(e).message;
    } finally {
        loading.value = false;
    }
}

async function send() {
    const text = body.value?.trim();
    if (!text) return;
    sending.value = true;
    error.value = '';
    try {
        comments.value.push(await communityApi.comment(props.postUuid, text));
        body.value = '';
        emit('count', 1);
    } catch (e) {
        error.value = toApiError(e).message;
    } finally {
        sending.value = false;
    }
}

async function remove(c: PostComment) {
    if (!window.confirm(t('community.confirmDeleteComment'))) return;
    try {
        await communityApi.deleteComment(c.uuid);
        comments.value = comments.value.filter((x) => x.uuid !== c.uuid);
        emit('count', -1);
    } catch (e) {
        error.value = toApiError(e).message;
    }
}

onMounted(async () => {
    await load();
    if (route.hash === '#comments') {
        await nextTick();
        document.getElementById('comments')?.scrollIntoView({ behavior: 'smooth' });
    }
});
</script>

<template>
    <section id="comments" aria-labelledby="comments-title" class="scroll-mt-24">
        <h2 id="comments-title" class="m-0 text-xl font-semibold text-plum">{{ t('community.comments') }}</h2>

        <div v-if="loading" class="mt-4 h-20 animate-pulse rounded-card bg-lavender-50" aria-busy="true" />
        <template v-else>
            <p v-if="comments.length === 0" class="mt-4 mb-0 text-ink-muted">{{ t('community.noComments') }}</p>
            <ul v-else class="mt-4 mb-0 flex list-none flex-col gap-4 p-0">
                <li v-for="c in comments" :key="c.uuid" class="rounded-card px-4 py-3" :class="c.author.is_post_author ? 'bg-lavender-50' : 'border border-line'">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <span class="font-semibold text-ink">{{ c.author.name }}</span>
                        <span v-if="c.author.is_post_author" class="rounded-full bg-white px-2 py-0.5 text-[12px] font-semibold text-plum">{{ t('community.author') }}</span>
                        <time :datetime="c.created_at" class="text-sm text-ink-muted">{{ timeAgo(c.created_at) }}</time>
                        <button v-if="c.can_delete" type="button" class="ml-auto text-sm text-ink-muted underline hover:text-kalyna" @click="remove(c)">{{ t('community.deleteComment') }}</button>
                    </div>
                    <p class="mt-1.5 mb-0 whitespace-pre-line text-ink">{{ c.body }}</p>
                </li>
            </ul>
            <div v-if="page < lastPage" class="mt-4">
                <BaseButton variant="secondary" @click="load(true)">{{ t('community.moreComments') }}</BaseButton>
            </div>

            <form v-if="auth.isAuthenticated" class="mt-6 flex flex-col gap-3" novalidate @submit.prevent="send">
                <BaseTextarea v-model="body" :label="t('community.yourComment')" :rows="3" :maxlength="2000" />
                <p v-if="error" role="alert" class="m-0 text-kalyna">{{ error }}</p>
                <div>
                    <BaseButton type="submit" :loading="sending" :disabled="!body?.trim()">{{ t('community.send') }}</BaseButton>
                </div>
            </form>
            <p v-else class="mt-6 mb-0 text-ink-muted">
                <RouterLink :to="{ name: 'login', query: { redirect: route.fullPath } }" class="font-semibold text-plum">{{ t('community.signIn') }}</RouterLink>
                {{ t('community.signInRest') }}
            </p>
        </template>
    </section>
</template>
