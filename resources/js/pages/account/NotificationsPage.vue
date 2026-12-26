<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import BaseButton from '@/components/ui/BaseButton.vue';
import { notificationsApi } from '@/api/notifications';
import { toApiError } from '@/api/http';
import { useNotificationsStore } from '@/stores/notifications';
import type { AppNotification } from '@/types/notification';
import { notificationLink, notificationText, timeAgo } from '@/utils/notification';

const { t } = useI18n();
const router = useRouter();
const store = useNotificationsStore();

const items = ref<AppNotification[]>([]);
const page = ref(1);
const lastPage = ref(1);
const unreadOnly = ref(false);
const loading = ref(true);
const loadingMore = ref(false);
const error = ref('');

const hasUnread = computed(() => store.unread > 0);

async function load(more = false) {
    if (more) loadingMore.value = true;
    else loading.value = true;
    error.value = '';
    try {
        const res = await notificationsApi.list({ page: more ? page.value + 1 : 1, unread: unreadOnly.value });
        items.value = more ? [...items.value, ...res.data] : res.data;
        page.value = res.meta.current_page;
        lastPage.value = res.meta.last_page;
        store.set(res.meta.unread);
    } catch (e) {
        error.value = toApiError(e).message;
    } finally {
        loading.value = false;
        loadingMore.value = false;
    }
}

function setFilter(value: boolean) {
    if (unreadOnly.value === value) return;
    unreadOnly.value = value;
    load();
}

async function open(n: AppNotification) {
    if (!n.read_at) {
        n.read_at = new Date().toISOString();
        store.set(store.unread - 1);
        notificationsApi.read(n.id).catch(() => undefined);
    }
    const link = notificationLink(n);
    if (link) await router.push(link);
}

async function readAll() {
    await notificationsApi.readAll();
    const now = new Date().toISOString();
    items.value = unreadOnly.value ? [] : items.value.map((n) => ({ ...n, read_at: n.read_at ?? now }));
    store.set(0);
}

onMounted(() => load());
</script>

<template>
    <div class="max-w-[820px]">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <h1 class="font-flair m-0 text-[40px] leading-tight font-bold tracking-[-0.015em] text-plum">{{ t('notifications.title') }}</h1>
            <BaseButton v-if="hasUnread" variant="secondary" @click="readAll">{{ t('notifications.readAll') }}</BaseButton>
        </div>

        <div class="mt-6 flex gap-2" role="group" :aria-label="t('notifications.filter')">
            <button
                v-for="opt in [false, true]"
                :key="String(opt)"
                type="button"
                class="h-10 rounded-full px-4 text-[15px] font-semibold"
                :class="unreadOnly === opt ? 'bg-plum text-white' : 'bg-lavender-50 text-plum hover:bg-lavender-100'"
                :aria-pressed="unreadOnly === opt"
                @click="setFilter(opt)"
            >{{ opt ? t('notifications.unreadOnly') : t('notifications.all') }}</button>
        </div>

        <div v-if="loading" class="mt-6 space-y-2" aria-busy="true" :aria-label="t('common.loading')">
            <div v-for="i in 4" :key="i" class="h-20 animate-pulse rounded-card bg-lavender-50" />
        </div>
        <div v-else-if="error" role="alert" class="mt-6 flex flex-col items-start gap-4 rounded-card border border-kalyna/30 bg-kalyna/5 p-6">
            <p class="m-0 text-kalyna">{{ error }}</p>
            <BaseButton variant="secondary" @click="load()">{{ t('common.retry') }}</BaseButton>
        </div>
        <p v-else-if="items.length === 0" class="mt-8 mb-0 text-lg text-ink-muted">
            {{ unreadOnly ? t('notifications.emptyUnread') : t('notifications.empty') }}
        </p>

        <template v-else>
            <ul class="mt-6 mb-0 flex list-none flex-col gap-2 p-0">
                <li v-for="n in items" :key="n.id">
                    <button
                        type="button"
                        class="flex w-full items-start gap-4 rounded-card border px-5 py-4 text-left transition-colors"
                        :class="n.read_at ? 'border-line bg-white hover:bg-lavender-50' : 'border-lavender-200 bg-lavender-50 hover:bg-lavender-100'"
                        @click="open(n)"
                    >
                        <span class="mt-2 h-2.5 w-2.5 shrink-0 rounded-full" :class="n.read_at ? 'bg-transparent' : 'bg-violet'" aria-hidden="true" />
                        <span class="min-w-0 flex-1">
                            <span class="block text-[16px] text-ink" :class="n.read_at ? '' : 'font-semibold'">{{ notificationText(n).title }}</span>
                            <span v-if="notificationText(n).detail" class="mt-1 block text-[15px] text-ink-soft">{{ notificationText(n).detail }}</span>
                            <span class="mt-1.5 block text-sm text-ink-muted">
                                <time :datetime="n.created_at">{{ timeAgo(n.created_at) }}</time>
                                <span v-if="!n.read_at" class="sr-only">, {{ t('notifications.unread') }}</span>
                            </span>
                        </span>
                    </button>
                </li>
            </ul>
            <div v-if="page < lastPage" class="mt-6">
                <BaseButton variant="secondary" :loading="loadingMore" @click="load(true)">{{ t('notifications.more') }}</BaseButton>
            </div>
        </template>

        <p class="mt-10 mb-0 text-[15px] text-ink-muted">
            {{ t('notifications.settingsHint') }}
            <RouterLink :to="{ name: 'account-settings', hash: '#notifications' }" class="font-semibold text-plum">{{ t('notifications.settingsLink') }}</RouterLink>
        </p>
    </div>
</template>
