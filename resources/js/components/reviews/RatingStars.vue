<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { formatRating } from '@/utils/format';

const props = withDefaults(defineProps<{ value: number; size?: number }>(), { size: 18 });
const { t } = useI18n();

/** Fill of each of the five stars, 0–1 (4.3 → 1,1,1,1,0.3) */
const fills = computed(() => [1, 2, 3, 4, 5].map((i) => Math.max(0, Math.min(1, props.value - (i - 1)))));
const uid = `rs-${Math.random().toString(36).slice(2, 9)}`;
</script>

<template>
    <span class="inline-flex items-center gap-0.5" role="img" :aria-label="t('reviews.starsLabel', { value: formatRating(value) })">
        <svg v-for="(f, i) in fills" :key="i" :width="size" :height="size" viewBox="0 0 24 24" aria-hidden="true">
            <defs>
                <linearGradient :id="`${uid}-${i}`">
                    <stop :offset="`${f * 100}%`" stop-color="var(--color-plum)" />
                    <stop :offset="`${f * 100}%`" stop-color="var(--color-lavender-200)" />
                </linearGradient>
            </defs>
            <path :fill="`url(#${uid}-${i})`" d="M12 2.8l2.8 5.9 6.4.8-4.7 4.4 1.2 6.4L12 17.1l-5.7 3.2 1.2-6.4-4.7-4.4 6.4-.8z" />
        </svg>
    </span>
</template>
