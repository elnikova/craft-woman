<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '@/components/ui/BaseButton.vue';
import PostCard from '@/components/community/PostCard.vue';
import PostEditor from '@/components/community/PostEditor.vue';
import { communityApi } from '@/api/community';
import { productsApi } from '@/api/products';
import { toApiError } from '@/api/http';
import type { Post } from '@/types/community';
import type { Product } from '@/types/product';
import { plural } from '@/utils/format';

const { t } = useI18n();
const posts = ref<Post[]>([]);
const products = ref<Product[]>([]);
const followers = ref(0);
const maxImages = ref(6);
const page = ref(1);
const lastPage = ref(1);
const loading = ref(true);
const error = ref('');
const editing = ref<string | null>(null);
const flash = ref('');

async function load(more = false) {
    if (!more) loading.value = true;
    error.value = '';
    try {
        const res = await communityApi.myPosts(more ? page.value + 1 : 1);
        posts.value = more ? [...posts.value, ...res.data] : res.data;
        page.value = res.meta.current_page;
        lastPage.value = res.meta.last_page;
        followers.value = res.meta.followers_count;
        maxImages.value = res.meta.max_images;
    } catch (e) {
        error.value = toApiError(e).message;
    } finally {
        loading.value = false;
    }
}

function created(post: Post) {
    posts.value = [post, ...posts.value];
    flash.value = t('studioPosts.published');
}

function updated(post: Post) {
    posts.value = posts.value.map((p) => (p.uuid === post.uuid ? post : p));
    editing.value = null;
    flash.value = t('studioPosts.saved');
}

async function remove(post: Post) {
    if (!window.confirm(t('studioPosts.confirmDelete'))) return;
    try {
        await communityApi.remove(post.uuid);
        posts.value = posts.value.filter((p) => p.uuid !== post.uuid);
        flash.value = t('studioPosts.deleted');
    } catch (e) {
        flash.value = toApiError(e).message;
    }
}

onMounted(async () => {
    await load();
    try {
        products.value = (await productsApi.mine('published')).data;
    } catch {
        products.value = [];
    }
});
</script>

<template>
    <div class="max-w-[820px]">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <h1 class="font-flair m-0 text-[40px] leading-tight font-bold tracking-[-0.015em] text-plum">{{ t('studioPosts.title') }}</h1>
            <span v-if="!loading && !error" class="text-ink-soft">{{ plural(followers, 'followers') }}</span>
        </div>
        <p class="mt-2 mb-0 max-w-[62ch] text-ink-muted">{{ t('studioPosts.lead') }}</p>

        <div v-if="loading" class="mt-8 h-72 animate-pulse rounded-card bg-lavender-50" aria-busy="true" :aria-label="t('common.loading')" />
        <div v-else-if="error" role="alert" class="mt-8 flex flex-col items-start gap-4 rounded-card border border-kalyna/30 bg-kalyna/5 p-6">
            <p class="m-0 text-kalyna">{{ error }}</p>
            <BaseButton variant="secondary" @click="load()">{{ t('common.retry') }}</BaseButton>
        </div>

        <template v-else>
            <section class="mt-8 rounded-card border border-line bg-white p-6" aria-labelledby="new-post">
                <h2 id="new-post" class="m-0 mb-5 text-xl font-bold text-plum">{{ t('studioPosts.new') }}</h2>
                <PostEditor :products="products" :max-images="maxImages" @saved="created" />
            </section>

            <p v-if="flash" role="status" class="mt-6 mb-0 rounded-[10px] bg-lavender-50 px-4 py-3 text-[15px] text-plum">{{ flash }}</p>

            <h2 class="mt-12 mb-0 text-xl font-bold text-plum">{{ t('studioPosts.yours') }}</h2>
            <p v-if="posts.length === 0" class="mt-4 mb-0 text-ink-muted">{{ t('studioPosts.empty') }}</p>
            <div v-else class="mt-5 flex flex-col gap-6">
                <template v-for="p in posts" :key="p.uuid">
                    <section v-if="editing === p.uuid" class="rounded-card border border-plum/30 bg-white p-6" :aria-label="t('studioPosts.editing')">
                        <PostEditor :post="p" :products="products" :max-images="maxImages" @saved="updated" @cancel="editing = null" />
                    </section>
                    <PostCard v-else :post="p" :show-maker="false">
                        <template #actions>
                            <span class="ml-auto flex gap-1">
                                <BaseButton variant="ghost" @click="editing = p.uuid">{{ t('studioPosts.edit') }}</BaseButton>
                                <BaseButton variant="ghost" @click="remove(p)">{{ t('studioPosts.delete') }}</BaseButton>
                            </span>
                        </template>
                    </PostCard>
                </template>
            </div>
            <div v-if="page < lastPage" class="mt-6">
                <BaseButton variant="secondary" @click="load(true)">{{ t('studioPosts.more') }}</BaseButton>
            </div>
        </template>
    </div>
</template>
