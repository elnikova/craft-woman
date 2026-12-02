<script setup lang="ts">
import { ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';

/** Five radio buttons drawn as stars: arrow keys move, the number keys work too */
defineProps<{ legend: string; error?: string }>();
const model = defineModel<number>({ required: true });
const { t } = useI18n();
const name = useId();
const hover = ref(0);
</script>

<template>
    <fieldset class="m-0 border-0 p-0">
        <legend class="mb-2 p-0 text-[15px] font-semibold text-ink">{{ legend }}</legend>
        <div class="flex items-center gap-1" @mouseleave="hover = 0">
            <label v-for="n in 5" :key="n" class="cursor-pointer rounded-full p-1 focus-within:outline-2 focus-within:outline-violet" @mouseenter="hover = n">
                <input v-model="model" type="radio" :name="name" :value="n" class="sr-only" />
                <span class="sr-only">{{ t('reviews.starOption', { n }) }}</span>
                <svg width="32" height="32" viewBox="0 0 24 24" aria-hidden="true">
                    <path
                        :fill="(hover || model) >= n ? 'var(--color-plum)' : 'transparent'"
                        stroke="var(--color-plum)"
                        stroke-width="1.4"
                        stroke-linejoin="round"
                        d="M12 2.8l2.8 5.9 6.4.8-4.7 4.4 1.2 6.4L12 17.1l-5.7 3.2 1.2-6.4-4.7-4.4 6.4-.8z"
                    />
                </svg>
            </label>
            <span class="ml-2 text-[15px] text-ink-muted" aria-hidden="true">{{ (hover || model) ? t(`reviews.scale.${hover || model}`) : '' }}</span>
        </div>
        <p v-if="error" class="mt-1 mb-0 text-[15px] text-kalyna">{{ error }}</p>
    </fieldset>
</template>
