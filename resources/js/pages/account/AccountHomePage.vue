<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { RouteLocationRaw } from 'vue-router';
import BaseButton from '@/components/ui/BaseButton.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import MakerStatusBadge from '@/components/makers/MakerStatusBadge.vue';
import { makersApi } from '@/api/makers';
import { ordersApi } from '@/api/orders';
import type { IconName } from '@/config/accountNav';
import { useAuthStore } from '@/stores/auth';
import type { MakerProfile } from '@/types/maker';
import type { Order } from '@/types/order';
import { formatPrice } from '@/utils/format';
import { deadlineOf, formatDeadline, useNow } from '@/utils/paymentDeadline';

const auth = useAuthStore();
const { t } = useI18n();

const firstName = computed(() => auth.user?.name.split(/\s+/)[0] ?? '');
const isAdmin = computed(() => auth.user?.role === 'admin');
const isMaker = computed(() => !isAdmin.value && (auth.user?.role === 'master' || auth.hasStudio));

const pendingMakers = ref<number | null>(null);
const myProfile = ref<MakerProfile | null>(null);

/** Unpaid online orders that will be cancelled automatically — reminded on every visit */
const recentOrders = ref<Order[]>([]);
const now = useNow();
const unpaid = computed(() =>
    recentOrders.value
        .map((o) => ({ order: o, deadline: deadlineOf(o, now.value) }))
        .filter((x) => x.deadline && !x.deadline.passed)
        .sort((a, b) => a.deadline!.msLeft - b.deadline!.msLeft),
);

onMounted(async () => {
    ordersApi
        .mine(1)
        .then((res) => (recentOrders.value = res.data))
        .catch(() => (recentOrders.value = []));
    try {
        if (isAdmin.value) pendingMakers.value = (await makersApi.reviewQueue('pending_review')).meta.total;
        if (isMaker.value) myProfile.value = await makersApi.mine();
    } catch {
        /* the cards just show their default state */
    }
});

interface Card {
    icon: IconName;
    title: string;
    text: string;
    to?: RouteLocationRaw;
}

const profileHint = computed(() => {
    const status = myProfile.value?.status ?? 'draft';
    return t(`accountHome.${status === 'pending_review' ? 'pending' : status}`);
});

const adminCards = computed<Card[]>(() => [
    { icon: 'users', title: t('accountNav.users'), text: t('accountHome.cards.users'), to: { name: 'admin-users' } },
    { icon: 'flag', title: t('accountNav.adminProducts'), text: t('accountHome.cards.adminProducts'), to: { name: 'admin-products' } },
    { icon: 'bag', title: t('accountNav.allOrders'), text: t('accountHome.cards.allOrders'), to: { name: 'admin-orders' } },
]);

const makerCards = computed<Card[]>(() => [
    { icon: 'box', title: t('accountNav.products'), text: t('accountHome.cards.products'), to: { name: 'studio-products' } },
    { icon: 'chart', title: t('accountNav.sales'), text: t('accountHome.cards.sales'), to: { name: 'studio-sales' } },
    { icon: 'book', title: t('accountNav.teaching'), text: t('accountHome.cards.courses') },
]);

const buyerCards = computed<Card[]>(() => [
    { icon: 'bag', title: t('accountNav.orders'), text: t('accountHome.cards.orders'), to: { name: 'account-orders' } },
    { icon: 'heart', title: t('accountNav.favorites'), text: t('accountHome.cards.favorites'), to: { name: 'account-favorites' } },
    { icon: 'settings', title: t('accountNav.settings'), text: t('accountHome.cards.settings'), to: { name: 'account-settings' } },
]);
</script>

<template>
    <div class="max-w-[1080px]">
        <h1 class="font-flair m-0 text-[36px] leading-tight font-bold tracking-[-0.015em] text-plum md:text-[44px]">
            {{ t('accountHome.greeting', { name: firstName }) }}
        </h1>

        <section v-if="unpaid.length" class="mt-6 rounded-card border border-notice-ink/20 bg-notice-bg p-5 text-notice-ink" aria-labelledby="unpaid-title">
            <h2 id="unpaid-title" class="m-0 text-lg font-semibold">{{ t('accountHome.unpaidTitle') }}</h2>
            <p class="mt-1 mb-0 text-[15px]">{{ t('accountHome.unpaidText') }}</p>
            <ul class="mt-3 mb-0 flex list-none flex-col gap-2 p-0">
                <li v-for="{ order, deadline } in unpaid" :key="order.uuid">
                    <RouterLink
                        :to="{ name: 'account-order', params: { number: order.order_number } }"
                        class="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-[10px] bg-white px-4 py-3 text-ink no-underline hover:ring-2 hover:ring-plum/30"
                    >
                        <span class="font-semibold text-plum">{{ t('orders.number', { number: order.order_number }) }}</span>
                        <span>{{ formatPrice(order.total.amount_minor, order.total.currency) }}</span>
                        <span class="ml-auto text-sm font-semibold" :class="deadline!.urgent ? 'text-kalyna' : 'text-notice-ink'">
                            {{ t('orders.payBy', { time: formatDeadline(deadline!.due) }) }}
                        </span>
                    </RouterLink>
                </li>
            </ul>
        </section>

        <!-- Administrator -->
        <div v-if="isAdmin" class="mt-8 grid gap-5 md:grid-cols-2">
            <RouterLink :to="{ name: 'admin-makers' }" class="group flex flex-col gap-3 rounded-card border border-line p-6 text-inherit no-underline hover:border-plum">
                <span class="grid h-11 w-11 place-items-center rounded-full bg-lavender-50 text-plum"><AppIcon name="check" /></span>
                <span class="text-[15px] text-ink-muted">{{ t('accountHome.pendingMakers') }}</span>
                <span class="font-flair text-5xl font-bold text-plum">{{ pendingMakers ?? '—' }}</span>
                <span class="font-semibold text-plum group-hover:underline">{{ t('accountHome.toQueue') }}</span>
            </RouterLink>
        </div>

        <!-- Maker -->
        <div v-else-if="isMaker" class="mt-8 flex flex-wrap items-center justify-between gap-6 rounded-card bg-lavender-50 p-6">
            <div>
                <div class="flex flex-wrap items-center gap-3">
                    <span class="text-lg font-semibold text-plum">{{ t('accountHome.studioProfile') }}</span>
                    <MakerStatusBadge v-if="myProfile?.status" :status="myProfile.status" />
                </div>
                <p class="mt-2 mb-0 text-ink-muted">{{ profileHint }}</p>
            </div>
            <BaseButton :to="{ name: 'studio' }">{{ t('accountHome.openProfile') }}</BaseButton>
        </div>

        <div class="mt-5 grid gap-5 md:grid-cols-3">
            <component
                :is="c.to ? 'RouterLink' : 'div'"
                v-for="c in isAdmin ? adminCards : isMaker ? [...makerCards, ...buyerCards.slice(0, 2)] : buyerCards"
                :key="c.title"
                :to="c.to"
                class="flex flex-col gap-2 rounded-card border p-6 text-inherit no-underline"
                :class="c.to ? 'border-line hover:border-plum' : 'border-dashed border-line-strong'"
            >
                <span class="grid h-11 w-11 place-items-center rounded-full bg-lavender-50 text-plum"><AppIcon :name="c.icon" /></span>
                <span class="font-semibold text-plum">{{ c.title }}</span>
                <span class="text-ink-muted">{{ c.text }}</span>
            </component>
        </div>

        <div v-if="!isAdmin && !isMaker" class="mt-5 flex flex-wrap items-center justify-between gap-6 rounded-card bg-lavender-50 p-6">
            <div>
                <div class="text-lg font-semibold text-plum">{{ t('accountHome.lookingTitle') }}</div>
                <p class="mt-1 mb-0 text-ink-muted">{{ t('accountHome.lookingText') }}</p>
            </div>
            <BaseButton :to="{ name: 'makers' }">{{ t('accountHome.seeMakers') }}</BaseButton>
        </div>
    </div>
</template>
