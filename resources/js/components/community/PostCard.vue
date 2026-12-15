<script setup lang="ts">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import MakerAvatar from '@/components/makers/MakerAvatar.vue';
import { communityApi } from '@/api/community';
import { useAuthStore } from '@/stores/auth';
import type { Post } from '@/types/community';
import { plural } from '@/utils/format';
import PriceTag from '@/components/ui/PriceTag.vue';
import { timeAgo } from '@/utils/notification';

const props = withDefaults(defineProps<{ post: Post; full?: boolean; showMaker?: boolean }>(), { full: false, showMaker: true });
const { t } = useI18n();
const auth = useAuthStore();
const router = useRouter();

const liked = ref(props.post.liked);
const likes = ref(props.post.likes_count);
const busy = ref(false);

/** In the feed long posts are cut; the post page shows everything */
const LIMIT = 420;
const long = computed(() => !props.full && props.post.body.length > LIMIT);
const text = computed(() => (long.value ? `${props.post.body.slice(0, LIMIT).trimEnd()}…` : props.post.body));
const linkHost = computed(() => {
    try {
        return props.post.link_url ? new URL(props.post.link_url).host.replace(/^www\./, '') : '';
    } catch {
        return props.post.link_url ?? '';
    }
});

async function toggleLike() {
    if (!auth.isAuthenticated) {
        await router.push({ name: 'login', query: { redirect: router.currentRoute.value.fullPath } });
        return;
    }
    if (busy.value) return;
    busy.value = true;
    // Optimistic, rolled back on error
    const was = liked.value;
    liked.value = !was;
    likes.value += was ? -1 : 1;
    try {
        const res = await (was ? communityApi.unlike(props.post.uuid) : communityApi.like(props.post.uuid));
        liked.value = res.liked;
        likes.value = res.likes_count;
    } catch {
        liked.value = was;
        likes.value += was ? 1 : -1;
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <article class="flex flex-col gap-4 rounded-[20px] border border-line bg-white p-6">
        <header v-if="showMaker && post.maker" class="flex items-center gap-3">
            <RouterLink :to="{ name: 'maker', params: { slug: post.maker.slug } }" tabindex="-1" aria-hidden="true" class="w-11 shrink-0">
                <MakerAvatar :uuid="post.maker.uuid" :name="post.maker.display_name" :src="post.maker.avatar_url" shape="circle" />
            </RouterLink>
            <div class="min-w-0">
                <RouterLink :to="{ name: 'maker', params: { slug: post.maker.slug } }" class="block truncate font-semibold text-plum no-underline hover:underline">{{ post.maker.display_name }}</RouterLink>
                <div class="text-sm text-ink-muted">
                    <time :datetime="post.created_at">{{ timeAgo(post.created_at) }}</time>
                    <span v-if="post.edited_at"> · {{ t('community.edited') }}</span>
                </div>
            </div>
        </header>
        <div v-else class="text-sm text-ink-muted">
            <time :datetime="post.created_at">{{ timeAgo(post.created_at) }}</time>
            <span v-if="post.edited_at"> · {{ t('community.edited') }}</span>
        </div>

        <p v-if="post.hidden" class="m-0 rounded-[10px] bg-notice-bg px-4 py-3 text-[15px] text-notice-ink">{{ t('community.hiddenNotice', { reason: post.hidden.reason }) }}</p>

        <p class="m-0 text-base leading-relaxed whitespace-pre-line text-ink">
            {{ text }}
            <RouterLink v-if="long" :to="{ name: 'community-post', params: { uuid: post.uuid } }" class="font-semibold text-plum">{{ t('community.readMore') }}</RouterLink>
        </p>

        <div v-if="post.images.length" class="grid gap-2" :class="post.images.length === 1 ? 'grid-cols-1' : 'grid-cols-2'">
            <img
                v-for="(img, i) in full ? post.images : post.images.slice(0, 4)"
                :key="img.uuid"
                :src="full ? img.url : (img.thumb_url ?? img.url)"
                :alt="t('community.photo', { n: i + 1 })"
                loading="lazy"
                class="aspect-[4/3] w-full rounded-[14px] bg-lavender-50 object-cover"
            />
        </div>

        <a v-if="post.link_url" :href="post.link_url" target="_blank" rel="noopener noreferrer nofollow" class="self-start text-[15px] font-semibold break-all text-plum">
            {{ linkHost }} ↗
        </a>

        <RouterLink
            v-if="post.product"
            :to="{ name: 'product', params: { slug: post.product.slug } }"
            class="flex items-center gap-4 rounded-card bg-lavender-50 p-3 text-inherit no-underline hover:bg-lavender-100"
        >
            <img v-if="post.product.image_url" :src="post.product.image_url" alt="" class="h-16 w-16 shrink-0 rounded-[10px] object-cover" />
            <span class="min-w-0">
                <span class="block truncate font-semibold text-ink">{{ post.product.name }}</span>
                <PriceTag :amount-minor="post.product.price_amount_minor" :currency="post.product.currency" class="text-plum" />
            </span>
        </RouterLink>

        <footer class="flex items-center gap-2 border-t border-line pt-3">
            <button
                type="button"
                class="inline-flex h-10 items-center gap-2 rounded-full px-3 text-[15px] hover:bg-lavender-50"
                :class="liked ? 'font-semibold text-plum' : 'text-ink-soft'"
                :aria-pressed="liked"
                :aria-label="liked ? t('community.unlike') : t('community.like')"
                @click="toggleLike"
            >
                <svg width="20" height="20" viewBox="0 0 24 24" :fill="liked ? 'currentColor' : 'none'" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true">
                    <path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z" />
                </svg>
                <span>{{ plural(likes, 'likes') }}</span>
            </button>
            <RouterLink
                v-if="!full"
                :to="{ name: 'community-post', params: { uuid: post.uuid }, hash: '#comments' }"
                class="inline-flex h-10 items-center gap-2 rounded-full px-3 text-[15px] text-ink-soft no-underline hover:bg-lavender-50"
            >
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true">
                    <path d="M4 5h16v11H9l-5 4V5z" />
                </svg>
                {{ plural(post.comments_count, 'comments') }}
            </RouterLink>
            <slot name="actions" />
        </footer>
    </article>
</template>
