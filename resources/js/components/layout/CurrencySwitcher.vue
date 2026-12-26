<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { CURRENCIES, useCurrencyStore } from '@/stores/currency';
import type { Currency } from '@/types/product';

const { t } = useI18n();
const currency = useCurrencyStore();
const SYMBOLS: Record<Currency, string> = { UAH: '₴', EUR: '€', USD: '$' };

// Rates are tiny and cached for an hour, so they load with the header
void currency.load();
</script>

<template>
    <!-- A native select: keyboard, screen readers and phones handle it without extra code -->
    <label v-if="currency.available" class="relative grid h-11 place-items-center">
        <span class="sr-only">{{ t('currency.label') }}</span>
        <select
            :value="currency.display ?? ''"
            class="h-11 cursor-pointer appearance-none rounded-full border border-lavender-200 bg-white pr-8 pl-3 text-sm font-semibold text-plum hover:border-plum focus:border-plum focus:outline-none"
            @change="currency.set((($event.target as HTMLSelectElement).value || null) as Currency | null)"
        >
            <option value="">{{ t('currency.asListed') }}</option>
            <option v-for="c in CURRENCIES" :key="c" :value="c">{{ t('currency.option', { symbol: SYMBOLS[c], code: c }) }}</option>
        </select>
        <svg class="pointer-events-none absolute right-3 text-plum" width="12" height="12" viewBox="0 0 12 12" aria-hidden="true">
            <path d="M2 4l4 4 4-4" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" />
        </svg>
    </label>
</template>
