<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '@/components/ui/BaseButton.vue';
import { useCurrencyStore } from '@/stores/currency';
import type { Currency, PriceQuery, PriceRange } from '@/types/product';

/**
 * "From – to" in one currency; without a choice it is the currency most listings use.
 * When the visitor picked a display currency in the header, the first choice is "≈ that currency":
 * the range then covers listings in every currency, converted at NBU rates (`convert=1`).
 * Placeholders show the real bounds.
 */
const props = withDefaults(defineProps<{ ranges: PriceRange[]; value: PriceQuery; inline?: boolean }>(), { inline: false });
const emit = defineEmits<{ apply: [value: PriceQuery] }>();
const { t } = useI18n();
const id = useId();

const rates = useCurrencyStore();
/** Select value of the converted mode */
const APPROX = 'approx';
const currency = ref<Currency | '' | typeof APPROX>('');
const min = ref('');
const max = ref('');
const error = ref('');

/** The visitor's display currency, when listings come in others too and rates are known */
const approxIn = computed<Currency | null>(() => {
    const to = rates.display;
    if (!to || !rates.available || props.ranges.length === 0) return null;
    return props.ranges.some((r) => r.currency !== to) ? to : null;
});
const options = computed(() => {
    const list: (Currency | typeof APPROX)[] = props.ranges.map((r) => r.currency);
    // Keep the chosen currency even if nothing in it matches the other filters right now
    if (props.value.currency && !props.value.convert && !list.includes(props.value.currency)) list.push(props.value.currency);
    if (approxIn.value) list.unshift(APPROX);
    return list;
});
const first = computed(() => options.value[0]);
const selected = computed(() => currency.value || first.value);
const approx = computed(() => selected.value === APPROX && approxIn.value !== null);
const chosen = computed<Currency | undefined>(() => (approx.value ? approxIn.value! : (selected.value as Currency | undefined)));
/** Real bounds; in the converted mode the lowest and highest of all currencies, converted */
const bounds = computed(() => {
    if (!approx.value) return props.ranges.find((r) => r.currency === chosen.value);
    const to = approxIn.value!;
    const conv = (minor: number, from: Currency) => (from === to ? minor : rates.convert(minor, from));
    const lows = props.ranges.map((r) => conv(r.min_amount_minor, r.currency)).filter((v): v is number => v !== null);
    const highs = props.ranges.map((r) => conv(r.max_amount_minor, r.currency)).filter((v): v is number => v !== null);
    return lows.length ? { currency: to, count: 0, min_amount_minor: Math.min(...lows), max_amount_minor: Math.max(...highs) } : undefined;
});
const active = computed(() => !!props.value.currency);
const label = (c: Currency | typeof APPROX) => (c === APPROX ? t('priceFilter.approx', { currency: approxIn.value }) : c);

const whole = (minor: number, up: boolean) => String(up ? Math.ceil(minor / 100) : Math.floor(minor / 100));

watch(
    () => props.value,
    (v) => {
        currency.value = v.convert ? APPROX : (v.currency ?? '');
        min.value = v.price_min ?? '';
        max.value = v.price_max ?? '';
        error.value = '';
    },
    { immediate: true },
);

function submit() {
    const lo = min.value.trim().replace(',', '.');
    const hi = max.value.trim().replace(',', '.');
    if ((lo && Number.isNaN(Number(lo))) || (hi && Number.isNaN(Number(hi))) || Number(lo) < 0 || Number(hi) < 0) {
        error.value = t('priceFilter.notNumber');
        return;
    }
    if (lo && hi && Number(lo) > Number(hi)) {
        error.value = t('priceFilter.order');
        return;
    }
    error.value = '';
    if (!lo && !hi && !currency.value) {
        emit('apply', {});
        return;
    }
    emit('apply', { currency: chosen.value, price_min: lo || undefined, price_max: hi || undefined, convert: approx.value ? '1' : undefined });
}

function clear() {
    min.value = '';
    max.value = '';
    currency.value = '';
    error.value = '';
    emit('apply', {});
}
</script>

<template>
    <form
        v-if="options.length"
        class="flex flex-col gap-2"
        :aria-labelledby="`${id}-title`"
        novalidate
        @submit.prevent="submit"
    >
        <component :is="inline ? 'span' : 'h2'" :id="`${id}-title`" class="m-0 text-[15px] font-semibold" :class="inline ? 'text-ink' : 'text-ink-soft'">{{ t('priceFilter.title') }}</component>
        <div :class="inline ? 'flex flex-wrap items-center gap-2' : 'flex flex-col gap-2'">
            <div class="flex items-center gap-2">
            <label v-if="options.length > 1" :for="`${id}-cur`" class="sr-only">{{ t('priceFilter.currency') }}</label>
            <select
                v-if="options.length > 1"
                :id="`${id}-cur`"
                v-model="currency"
                class="h-11 rounded-control border-[1.5px] border-line-strong bg-white px-2 text-[15px] text-ink focus:border-plum focus:outline-none"
            >
                <option value="">{{ label(options[0]!) }}</option>
                <option v-for="c in options.slice(1)" :key="c" :value="c">{{ label(c) }}</option>
            </select>
            <span v-else class="text-[15px] text-ink-muted">{{ approx ? label(APPROX) : chosen }}</span>
            <label :for="`${id}-min`" class="sr-only">{{ t('priceFilter.from') }}</label>
            <input
                :id="`${id}-min`"
                :class="inline ? 'w-[96px]' : 'w-0 min-w-0 flex-1'"
                v-model="min"
                inputmode="decimal"
                :placeholder="bounds ? t('priceFilter.fromN', { n: whole(bounds.min_amount_minor, false) }) : t('priceFilter.from')"
                class="h-11 rounded-control border-[1.5px] border-line-strong bg-white px-3 text-[15px] focus:border-plum focus:outline-none"
                :aria-invalid="!!error"
                :aria-describedby="error ? `${id}-err` : undefined"
            />
            <span aria-hidden="true" class="text-ink-muted">–</span>
            <label :for="`${id}-max`" class="sr-only">{{ t('priceFilter.to') }}</label>
            <input
                :id="`${id}-max`"
                :class="inline ? 'w-[96px]' : 'w-0 min-w-0 flex-1'"
                v-model="max"
                inputmode="decimal"
                :placeholder="bounds ? t('priceFilter.toN', { n: whole(bounds.max_amount_minor, true) }) : t('priceFilter.to')"
                class="h-11 rounded-control border-[1.5px] border-line-strong bg-white px-3 text-[15px] focus:border-plum focus:outline-none"
                :aria-invalid="!!error"
                :aria-describedby="error ? `${id}-err` : undefined"
            />
            </div>
            <div class="flex items-center gap-2">
                <BaseButton type="submit" variant="secondary">{{ t('priceFilter.apply') }}</BaseButton>
                <button v-if="active" type="button" class="h-11 px-2 text-[15px] text-plum underline" @click="clear">{{ t('priceFilter.clear') }}</button>
            </div>
        </div>
        <p v-if="error" :id="`${id}-err`" role="alert" class="m-0 text-[15px] text-kalyna">{{ error }}</p>
        <p v-else-if="approx" class="m-0 text-sm text-ink-muted">{{ t('priceFilter.approxNote') }}</p>
        <p v-else-if="options.length > 1 && !inline" class="m-0 text-sm text-ink-muted">{{ t('priceFilter.oneCurrency') }}</p>
    </form>
</template>
