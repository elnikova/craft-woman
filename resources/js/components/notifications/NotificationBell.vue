<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { useNotificationsStore } from '@/stores/notifications';

const { t } = useI18n();
const notifications = useNotificationsStore();
</script>

<template>
    <RouterLink
        :to="{ name: 'account-notifications' }"
        :aria-label="notifications.unread ? t('notifications.bellCount', { n: notifications.unread }) : t('notifications.bell')"
        class="relative grid h-11 w-11 place-items-center rounded-full text-plum"
    >
        <span
            v-if="notifications.unread"
            class="absolute top-0.5 right-0 grid h-5 min-w-5 place-items-center rounded-full bg-plum px-1 text-[11px] leading-none font-bold text-white"
            aria-hidden="true"
            >{{ notifications.unread > 99 ? '99+' : notifications.unread }}</span
        >
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M6 16V11a6 6 0 0 1 12 0v5l1.5 2h-15L6 16z" />
            <path d="M10 20a2 2 0 0 0 4 0" />
        </svg>
    </RouterLink>
</template>
