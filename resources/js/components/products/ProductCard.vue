<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { Product } from '@/types/product';
import PriceTag from '@/components/ui/PriceTag.vue';
import ProductCover from './ProductCover.vue';
import FavoriteButton from './FavoriteButton.vue';
import RatingBadge from '@/components/reviews/RatingBadge.vue';

const props = defineProps<{ product: Product }>();
const { t } = useI18n();

/** "from …" when variants have different prices */
const priceFrom = computed(() => {
    const prices = props.product.variants.map((v) => v.price.amount_minor);
    return {
        amount: prices.length ? Math.min(...prices) : props.product.price.amount_minor,
        from: prices.length > 1 && new Set(prices).size > 1,
    };
});

const soldOut = computed(() => !props.product.is_digital && props.product.variants.length > 0 && props.product.variants.every((v) => !v.in_stock));
</script>

<template>
    <article class="flex flex-col gap-3">
        <div class="relative">
            <RouterLink :to="{ name: 'product', params: { slug: product.slug } }" tabindex="-1" aria-hidden="true">
                <ProductCover :uuid="product.uuid" :name="product.name" :src="product.images[0]?.thumb_url ?? product.images[0]?.url" />
            </RouterLink>
            <span v-if="product.is_digital" class="absolute top-3 left-3 rounded-lg bg-plum px-2.5 py-1.5 text-[13px] font-medium text-white">{{ t('common.digitalFile') }}</span>
            <span v-else-if="soldOut" class="absolute top-3 left-3 rounded-lg bg-white px-2.5 py-1.5 text-[13px] font-medium text-ink">{{ t('common.soldOut') }}</span>
            <FavoriteButton :uuid="product.uuid" :name="product.name" class="absolute top-3 right-3" />
        </div>
        <RouterLink
            :to="{ name: 'product', params: { slug: product.slug } }"
            class="text-[17px] leading-snug font-semibold text-ink no-underline hover:underline hover:underline-offset-4"
        >
            <span :lang="product.content_locale">{{ product.name }}</span>
        </RouterLink>
        <RouterLink v-if="product.maker" :to="{ name: 'maker', params: { slug: product.maker.slug } }" class="text-sm text-ink-muted no-underline hover:text-plum">
            {{ product.maker.display_name }}
        </RouterLink>
        <div class="flex flex-wrap items-end justify-between gap-2">
            <PriceTag :amount-minor="priceFrom.amount" :currency="product.price.currency" :from="priceFrom.from" class="text-lg font-bold text-plum" />
            <RatingBadge :rating="product.rating" class="!text-sm" />
        </div>
    </article>
</template>
