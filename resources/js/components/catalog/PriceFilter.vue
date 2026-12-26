<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '@/components/ui/BaseButton.vue';
import { useCurrencyStore } from '@/stores/currency';
import type { Currency, PriceQuery, PriceRange } from '@/types/product';
import { PRICE_LIMITS, inPriceLimits, parseAmount } from '@/utils/priceFilter';

/**
 * "From – to" in one currency; without a choice it is the currency most listings use.
 * When the visitor picked a display currency in the header, the first choice is "≈ that currency":
 * the range then covers listings in every currency, converted at NBU rates (`convert=1`).
 * A link with `convert=1` keeps its own currency: the approximate range stays in it, whatever the
 * visitor's display currency is. Without rates the same currency is offered as an exact choice.
 * Placeholders show the real bounds; amounts are checked against PRICE_LIMITS before anything is sent.
 */
const props = withDefaults(defineProps<{ ranges: PriceRange[]; value: PriceQuery; inline?: boolean }>(), { inline: false });
const emit = defineEmits<{ apply: [value: PriceQuery] }>();
const { t } = useI18n();
const id = useId();

const rates = useCurrencyStore();
/** Select value of the converted mode */
const APPROX = 'approx';
/** What the visitor picked; '' is the first option */
const currency = ref<Currency | '' | typeof APPROX>('');
const min = ref('');
const max = ref('');
const error = ref('');
/** The visitor changed the currency since the filter was last applied */
const picked = ref(false);

/**
 * Currency of the converted mode, when it can be offered: the visitor picked a display currency,
 * rates are known and listings come in other currencies too. An active converted filter keeps its own currency.
 */
const approxIn = computed<Currency | null>(() => {
    if (!rates.display || !rates.available || props.ranges.length === 0) return null;
    const to = props.value.convert && props.value.currency ? props.value.currency : rates.display;
    return props.ranges.some((r) => r.currency !== to) ? to : null;
});
const options = computed(() => {
    const list: (Currency | typeof APPROX)[] = props.ranges.map((r) => r.currency);
    // Keep the chosen currency even if nothing in it matches the other filters right now
    if (props.value.currency && !list.includes(props.value.currency)) list.push(props.value.currency);
    if (approxIn.value) list.unshift(APPROX);
    return list;
});
const first = computed(() => options.value[0]);
/** Always one of the options: a converted filter whose "≈" can't be offered falls back to its real currency */
const selected = computed(() => {
    const c = currency.value === APPROX && !approxIn.value ? (props.value.currency ?? '') : currency.value;
    return c && options.value.includes(c) ? c : first.value;
});
/** Select value: '' stands for the first option */
const selectValue = computed({
    get: () => (selected.value === first.value ? '' : selected.value),
    set: (v: Currency | '' | typeof APPROX) => {
        currency.value = v;
        picked.value = true;
    },
});
const approx = computed(() => selected.value === APPROX && approxIn.value !== null);
/** A `convert=1` link whose "≈" can't be offered keeps `convert` as long as its currency stays chosen */
const keepConvert = computed(() => !!props.value.convert && !approxIn.value && selected.value === props.value.currency);
const chosen = computed<Currency | undefined>(() => (approx.value ? approxIn.value! : (selected.value as Currency | undefined)));
/** Real bounds; in the converted mode the lowest and highest of all currencies, converted */
const bounds = computed(() => {
    if (!approx.value) return props.ranges.find((r) => r.currency === chosen.value);
    const to = approxIn.value!;
    // Into the range's currency, which may differ from the display one (a converted link keeps its own)
    const r = rates.rates?.rates;
    const conv = (minor: number, from: Currency) =>
        from === to ? minor : r?.[from] && r[to] ? Math.round((minor * r[from]) / r[to]) : null;
    const lows = props.ranges.map((r) => conv(r.min_amount_minor, r.currency)).filter((v): v is number => v !== null);
    const highs = props.ranges.map((r) => conv(r.max_amount_minor, r.currency)).filter((v): v is number => v !== null);
    return lows.length ? { currency: to, count: 0, min_amount_minor: Math.min(...lows), max_amount_minor: Math.max(...highs) } : undefined;
});
const active = computed(() => !!props.value.currency);
const label = (c: Currency | typeof APPROX) => (c === APPROX ? t('priceFilter.approx', { currency: approxIn.value }) : c);

const whole = (minor: number, up: boolean) => (up ? Math.ceil(minor / 100) : Math.floor(minor / 100));
/**
 * Placeholder bounds, kept inside PRICE_LIMITS so a suggested amount is never refused on Apply.
 * When the rounded prices all sit at or beyond one end of the limits (lowest at or above the max,
 * or highest at or below the min, e.g. all free), clamping would collapse both bounds onto that end,
 * so the limits' full range is shown instead. Prices that are all equal inside the limits still give
 * equal bounds (only 50 EUR: "from 50 – to 50"), since that is the real range.
 */
const hint = computed(() => {
    if (!bounds.value) return null;
    const { min: lo, max: hi } = PRICE_LIMITS[bounds.value.currency];
    const from = whole(bounds.value.min_amount_minor, false);
    const to = whole(bounds.value.max_amount_minor, true);
    if (from >= hi || to <= lo) return { from: String(lo), to: String(hi) };
    const clamp = (n: number) => String(Math.min(hi, Math.max(lo, n)));
    return { from: clamp(from), to: clamp(to) };
});

watch(
    () => props.value,
    (v) => {
        currency.value = v.convert && approxIn.value ? APPROX : (v.currency ?? '');
        picked.value = false;
        min.value = v.price_min ?? '';
        max.value = v.price_max ?? '';
        error.value = '';
    },
    { immediate: true },
);
// Rates usually arrive after the page: a converted link then gets its "≈" back, unless the visitor chose otherwise
watch(approxIn, (to) => {
    if (to && props.value.convert && !picked.value && currency.value === props.value.currency) currency.value = APPROX;
});

function submit() {
    const rawLo = min.value.trim();
    const rawHi = max.value.trim();
    // Same format check as readPrice: whatever is sent is kept after a reload
    const lo = rawLo ? parseAmount(rawLo) : '';
    const hi = rawHi ? parseAmount(rawHi) : '';
    if (lo === undefined || hi === undefined) {
        error.value = t('priceFilter.notNumber');
        return;
    }
    if (lo && hi && Number(lo) > Number(hi)) {
        error.value = t('priceFilter.order');
        return;
    }
    const cur = chosen.value;
    if (cur && ((lo && !inPriceLimits(lo, cur)) || (hi && !inPriceLimits(hi, cur)))) {
        error.value = t('priceFilter.limits', { ...PRICE_LIMITS[cur], currency: cur });
        return;
    }
    error.value = '';
    if (!lo && !hi && !currency.value) {
        emit('apply', {});
        return;
    }
    emit('apply', {
        currency: cur,
        price_min: lo || undefined,
        price_max: hi || undefined,
        convert: approx.value || keepConvert.value ? '1' : undefined,
    });
}

function clear() {
    min.value = '';
    max.value = '';
    currency.value = '';
    picked.value = false;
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
                v-model="selectValue"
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
                :placeholder="hint ? t('priceFilter.fromN', { n: hint.from }) : t('priceFilter.from')"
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
                :placeholder="hint ? t('priceFilter.toN', { n: hint.to }) : t('priceFilter.to')"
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
