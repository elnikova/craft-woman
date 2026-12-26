<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '@/components/ui/BaseButton.vue';
import StatusPill from '@/components/orders/StatusPill.vue';
import ProductCover from '@/components/products/ProductCover.vue';
import { ordersApi } from '@/api/orders';
import { toApiError } from '@/api/http';
import type { Order } from '@/types/order';
import { formatPrice, plural } from '@/utils/format';
import { formatDate } from '@/utils/orderStatus';
import { deadlineOf, formatDeadline, useNow } from '@/utils/paymentDeadline';

const { t } = useI18n();
const orders = ref<Order[]>([]);
const page = ref(1);
const lastPage = ref(1);
const loading = ref(true);
const error = ref('');

async function load(p = 1) {
    loading.value = true;
    error.value = '';
    try {
        const res = await ordersApi.mine(p);
        orders.value = p === 1 ? res.data : [...orders.value, ...res.data];
        page.value = res.meta.current_page;
        lastPage.value = res.meta.last_page;
    } catch (e) {
        error.value = toApiError(e).message;
    } finally {
        loading.value = false;
    }
}

const items = (o: Order) => o.groups.flatMap((g) => g.items);
const count = (o: Order) => items(o).reduce((s, i) => s + i.quantity, 0);
const now = useNow();

onMounted(() => load());
</script>

<template>
    <div class="max-w-[1080px]">
        <h1 class="font-flair m-0 text-[40px] leading-tight font-bold tracking-[-0.015em] text-plum">{{ t('orders.title') }}</h1>

        <div v-if="loading && orders.length === 0" class="mt-8 space-y-3" aria-busy="true" :aria-label="t('common.loading')">
            <div v-for="i in 3" :key="i" class="h-24 animate-pulse rounded-card bg-lavender-50" />
        </div>

        <div v-else-if="error" role="alert" class="mt-8 flex flex-col items-start gap-4 rounded-card border border-kalyna/30 bg-kalyna/5 p-6">
            <p class="m-0 text-kalyna">{{ error }}</p>
            <BaseButton variant="secondary" @click="load()">{{ t('common.retry') }}</BaseButton>
        </div>

        <div v-else-if="orders.length === 0" class="mt-10 flex flex-col items-start gap-4">
            <p class="m-0 text-lg text-ink-muted">{{ t('orders.empty') }}</p>
            <BaseButton :to="{ name: 'catalog' }">{{ t('common.toCatalog') }}</BaseButton>
        </div>

        <template v-else>
            <ul class="mt-8 mb-0 flex list-none flex-col gap-3 p-0">
                <li v-for="o in orders" :key="o.uuid">
                    <RouterLink
                        :to="{ name: 'account-order', params: { number: o.order_number } }"
                        class="flex flex-wrap items-center gap-5 rounded-card border border-line p-4 text-inherit no-underline hover:border-plum"
                    >
                        <div class="flex -space-x-4">
                            <ProductCover
                                v-for="i in items(o).slice(0, 3)"
                                :key="i.uuid"
                                :uuid="i.product_uuid ?? i.uuid"
                                :name="i.name"
                                :src="i.image_url"
                                class="!w-14 rounded-[10px] ring-2 ring-white"
                            />
                        </div>
                        <div class="min-w-0 flex-[1_1_220px]">
                            <div class="font-semibold text-plum">{{ t('orders.number', { number: o.order_number }) }}</div>
                            <div class="mt-0.5 text-sm text-ink-muted">
                                {{ formatDate(o.placed_at) }} · {{ plural(count(o), 'items') }}
                            </div>
                            <div
                                v-if="deadlineOf(o, now) && !deadlineOf(o, now)!.passed"
                                class="mt-1 text-sm font-semibold"
                                :class="deadlineOf(o, now)!.urgent ? 'text-kalyna' : 'text-notice-ink'"
                            >
                                {{ t('orders.payBy', { time: formatDeadline(o.payment_due_at!) }) }}
                            </div>
                            <div v-else-if="o.expired_at" class="mt-1 text-sm text-kalyna">{{ t('orders.expired') }}</div>
                        </div>
                        <div class="w-28 text-right font-bold text-plum">{{ formatPrice(o.total.amount_minor, o.total.currency) }}</div>
                        <StatusPill :status="o.status" />
                    </RouterLink>
                </li>
            </ul>
            <BaseButton v-if="page < lastPage" variant="secondary" class="mt-6" :loading="loading" @click="load(page + 1)">{{ t('common.showMore') }}</BaseButton>
        </template>
    </div>
</template>
