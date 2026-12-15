import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import { type ExchangeRates, exchangeRatesApi } from '@/api/exchangeRates';
import type { Currency } from '@/types/product';

export const CURRENCIES: Currency[] = ['UAH', 'EUR', 'USD'];
const KEY = 'cw.currency';

function stored(): Currency | null {
    try {
        const v = localStorage.getItem(KEY);
        return CURRENCIES.includes(v as Currency) ? (v as Currency) : null;
    } catch {
        return null;
    }
}

/**
 * The currency a visitor wants to see prices in. Display only: makers set prices in their own currency,
 * and that is what checkout charges. `null` shows prices as listed.
 */
export const useCurrencyStore = defineStore('currency', () => {
    const display = ref<Currency | null>(stored());
    const rates = ref<ExchangeRates | null>(null);
    let loading: Promise<void> | null = null;

    /** Rates load once per visit; without them prices simply stay as listed */
    function load(): Promise<void> {
        loading ??= exchangeRatesApi
            .current()
            .then((r) => {
                rates.value = r;
            })
            .catch(() => {
                loading = null; // try again next time
            });
        return loading;
    }

    function set(currency: Currency | null) {
        display.value = currency;
        try {
            if (currency) localStorage.setItem(KEY, currency);
            else localStorage.removeItem(KEY);
        } catch {
            /* private mode: the choice lasts for this visit */
        }
        if (currency) void load();
    }

    /** The switcher is offered only when rates exist */
    const available = computed(() => rates.value !== null);

    /** Amount in the display currency (minor units), or null when there is nothing to convert */
    function convert(amountMinor: number, from: Currency): number | null {
        const to = display.value;
        const r = rates.value?.rates;
        if (!to || to === from || !r?.[from] || !r[to]) return null;
        return Math.round((amountMinor * r[from]) / r[to]);
    }

    return { display, rates, available, load, set, convert };
});
