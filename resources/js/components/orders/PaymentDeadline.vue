<script setup lang="ts">
import { toRef } from 'vue';
import { useI18n } from 'vue-i18n';
import type { Order } from '@/types/order';
import { formatDeadline, formatLeft, useDeadline } from '@/utils/paymentDeadline';

/** Warns that an unpaid online order will be cancelled automatically. Renders nothing otherwise. */
const props = defineProps<{ order: Pick<Order, 'status' | 'payment_due_at'> }>();
const { t } = useI18n();
const deadline = useDeadline(toRef(props, 'order'));
</script>

<template>
    <div
        v-if="deadline"
        role="status"
        class="flex flex-col gap-1 rounded-card p-5 text-[15px]"
        :class="deadline.urgent ? 'border border-kalyna/40 bg-kalyna/5 text-kalyna' : 'bg-notice-bg text-notice-ink'"
    >
        <template v-if="deadline.passed">
            <p class="m-0 font-semibold">{{ t('order.deadlinePassed') }}</p>
        </template>
        <template v-else>
            <p class="m-0 font-semibold">
                {{ t('order.deadline', { time: formatDeadline(deadline.due) }) }}
                {{ deadline.urgent ? '' : t('order.deadlineLeft', { left: formatLeft(deadline.msLeft) }) }}
            </p>
            <p class="m-0">
                {{ deadline.urgent ? t('order.deadlineUrgent', { left: formatLeft(deadline.msLeft) }) : t('order.deadlineNote') }}
            </p>
        </template>
    </div>
</template>
