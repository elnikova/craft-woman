<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { INTL_LOCALE, currentLocale } from '@/i18n';
import { useCurrencyStore } from '@/stores/currency';
import type { Currency } from '@/types/product';
import { formatPrice } from '@/utils/format';

/**
 * A price as the maker set it, plus an approximate amount in the visitor's currency when they chose one.
 * `charged` (cart, checkout) keeps the real amount first, because that is what is paid.
 */
const props = withDefaults(defineProps<{ amountMinor: number; currency: Currency | string; from?: boolean; charged?: boolean }>(), {
    from: false,
    charged: false,
});
const { t } = useI18n();
const currency = useCurrencyStore();

const listed = computed(() => formatPrice(props.amountMinor, props.currency));
const converted = computed(() => currency.convert(props.amountMinor, props.currency as Currency));
/** Whole units: cents of an approximation would suggest precision it doesn't have */
const approx = computed(() =>
    converted.value === null
        ? ''
        : new Intl.NumberFormat(INTL_LOCALE[currentLocale()], { style: 'currency', currency: currency.display!, maximumFractionDigits: 0 }).format(converted.value / 100),
);
const note = computed(() => {
    const date = currency.rates?.date;
    return date
        ? t('currency.rateNote', { date: new Intl.DateTimeFormat(INTL_LOCALE[currentLocale()], { day: 'numeric', month: 'long' }).format(calendarDate(date)), currency: props.currency })
        : t('currency.rateNoteUndated', { currency: props.currency });
});
/** "2026-12-15" is a calendar day: read as local midnight, not UTC, so it doesn't turn into the 14th in America */
function calendarDate(iso: string): Date {
    const [y = 1970, m = 1, d = 1] = iso.split('-').map(Number);
    return new Date(y, m - 1, d);
}
const withFrom = (price: string) => (props.from ? t('common.from', { price }) : price);
</script>

<template>
    <span v-if="converted === null">{{ withFrom(listed) }}</span>
    <span v-else-if="charged" class="inline-flex flex-col leading-tight" :title="note">
        <span>{{ withFrom(listed) }}</span>
        <span class="text-[0.6em] font-normal text-ink-muted"><span aria-hidden="true">{{ '≈ ' }}</span><span class="sr-only">{{ `${t('currency.approx')} ` }}</span>{{ approx }}</span>
    </span>
    <span v-else class="inline-flex flex-col leading-tight" :title="note">
        <span><span aria-hidden="true">{{ '≈ ' }}</span><span class="sr-only">{{ `${t('currency.approx')} ` }}</span>{{ withFrom(approx) }}</span>
        <span class="text-[0.7em] font-normal text-ink-muted"><span class="sr-only">{{ `, ${t('currency.listed')}: ` }}</span>{{ listed }}</span>
    </span>
</template>
