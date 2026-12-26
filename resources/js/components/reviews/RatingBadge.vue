<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import type { Rating } from '@/types/review';
import { formatRating, plural } from '@/utils/format';

/** Compact "★ 4,6 · 12 відгуків"; nothing until the first review */
defineProps<{ rating?: Rating | null; link?: boolean }>();
const { t } = useI18n();
</script>

<template>
    <component
        :is="link ? 'a' : 'span'"
        v-if="rating && rating.count > 0 && rating.average !== null"
        :href="link ? '#reviews' : undefined"
        class="inline-flex items-center gap-1.5 text-[15px] text-ink no-underline"
        :aria-label="t('reviews.badgeLabel', { value: formatRating(rating.average), count: plural(rating.count, 'reviews') })"
    >
        <svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path fill="var(--color-plum)" d="M12 2.8l2.8 5.9 6.4.8-4.7 4.4 1.2 6.4L12 17.1l-5.7 3.2 1.2-6.4-4.7-4.4 6.4-.8z" /></svg>
        <span class="font-semibold" aria-hidden="true">{{ formatRating(rating.average) }}</span>
        <span class="text-ink-muted" :class="link ? 'underline' : ''" aria-hidden="true">· {{ plural(rating.count, 'reviews') }}</span>
    </component>
</template>
