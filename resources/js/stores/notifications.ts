import { defineStore } from 'pinia';
import { ref } from 'vue';
import { notificationsApi } from '@/api/notifications';

/** How often the bell asks for new notifications while the tab is visible */
const POLL_MS = 60_000;

/** The unread counter behind the bell in the site header and the account header */
export const useNotificationsStore = defineStore('notifications', () => {
    const unread = ref(0);
    let timer: number | undefined;
    let active = false;

    async function refresh() {
        if (!active) return;
        try {
            unread.value = await notificationsApi.unreadCount();
        } catch {
            // Keep the last known number; the next tick tries again
        }
    }

    function onVisibility() {
        if (document.visibilityState === 'visible') refresh();
    }

    /** Start (signed in) or stop (signed out) polling */
    function track(isAuthenticated: boolean) {
        active = isAuthenticated;
        window.clearInterval(timer);
        document.removeEventListener('visibilitychange', onVisibility);
        if (!isAuthenticated) {
            unread.value = 0;
            return;
        }
        refresh();
        timer = window.setInterval(() => {
            if (document.visibilityState === 'visible') refresh();
        }, POLL_MS);
        document.addEventListener('visibilitychange', onVisibility);
    }

    function set(count: number) {
        unread.value = Math.max(0, count);
    }

    return { unread, refresh, track, set };
});
