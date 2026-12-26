<script setup lang="ts">
import { watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useAuthStore } from '@/stores/auth';
import { useCartStore } from '@/stores/cart';
import { useFavoritesStore } from '@/stores/favorites';
import { useNotificationsStore } from '@/stores/notifications';

const auth = useAuthStore();
const cart = useCartStore();
const favorites = useFavoritesStore();
const notifications = useNotificationsStore();
const { locale } = useI18n();

// Load the cart, favorites and the notification counter after the session check and whenever the user signs in or out
watch(
    () => [auth.checked, auth.user?.uuid] as const,
    ([checked]) => {
        if (!checked) return;
        cart.sync(auth.isAuthenticated);
        favorites.load(auth.isAuthenticated);
        notifications.track(auth.isAuthenticated);
    },
    { immediate: true },
);

// Cart item names come from the API in the interface language
watch(locale, () => {
    if (auth.checked) cart.load().catch(() => undefined);
});
</script>

<template>
    <!-- The router guard checks the session (stores/auth → fetchUser) -->
    <RouterView />
</template>
