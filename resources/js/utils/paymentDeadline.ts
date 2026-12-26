import { computed, onBeforeUnmount, onMounted, ref, type Ref } from 'vue';
import { INTL_LOCALE, currentLocale } from '@/i18n';
import type { Order } from '@/types/order';
import { plural } from './format';

/** Below this the deadline is shown as urgent (matches config orders.payment_reminder_hours) */
export const REMINDER_HOURS = 3;

/** A clock that ticks every 30 s, so countdowns stay fresh without re-rendering every second */
export function useNow(intervalMs = 30_000): Ref<number> {
    const now = ref(Date.now());
    let timer: ReturnType<typeof setInterval> | undefined;
    onMounted(() => (timer = setInterval(() => (now.value = Date.now()), intervalMs)));
    onBeforeUnmount(() => clearInterval(timer));
    return now;
}

export interface Deadline {
    due: string;
    msLeft: number;
    urgent: boolean;
    passed: boolean;
}

/** Deadline of an unpaid online order, or null when there is nothing to pay */
export function deadlineOf(order: Pick<Order, 'status' | 'payment_due_at'>, now: number): Deadline | null {
    if (order.status !== 'pending_payment' || !order.payment_due_at) return null;
    const msLeft = new Date(order.payment_due_at).getTime() - now;
    return { due: order.payment_due_at, msLeft, urgent: msLeft <= REMINDER_HOURS * 3_600_000, passed: msLeft <= 0 };
}

export function useDeadline(order: Ref<Pick<Order, 'status' | 'payment_due_at'> | null>) {
    const now = useNow();
    return computed(() => (order.value ? deadlineOf(order.value, now.value) : null));
}

/** "23 год 12 хв", "45 хв" — rounded up so it never says 0 while time is left */
export function formatLeft(ms: number): string {
    const minutes = Math.max(1, Math.ceil(ms / 60_000));
    const h = Math.floor(minutes / 60);
    const m = minutes % 60;
    return [h ? plural(h, 'hoursShort') : '', m ? plural(m, 'minutesShort') : ''].filter(Boolean).join(' ');
}

/** "26 листопада, 16:40" in the reader's time zone */
export function formatDeadline(iso: string): string {
    return new Intl.DateTimeFormat(INTL_LOCALE[currentLocale()], { day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit' }).format(new Date(iso));
}
