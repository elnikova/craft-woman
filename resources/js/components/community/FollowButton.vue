<script setup lang="ts">
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import BaseButton from '@/components/ui/BaseButton.vue';
import { communityApi } from '@/api/community';
import { toApiError } from '@/api/http';
import { useAuthStore } from '@/stores/auth';
import type { FollowState } from '@/types/community';
import { plural } from '@/utils/format';

/** Follow / unfollow a maker, with the follower count */
const props = defineProps<{ slug: string }>();
const { t } = useI18n();
const auth = useAuthStore();
const router = useRouter();

const state = ref<FollowState | null>(null);
const busy = ref(false);
const error = ref('');

async function load() {
    try {
        state.value = await communityApi.followState(props.slug);
    } catch {
        state.value = null;
    }
}

async function toggle() {
    if (!auth.isAuthenticated) {
        await router.push({ name: 'login', query: { redirect: router.currentRoute.value.fullPath } });
        return;
    }
    if (!state.value) return;
    busy.value = true;
    error.value = '';
    try {
        state.value = await (state.value.is_following ? communityApi.unfollow(props.slug) : communityApi.follow(props.slug));
    } catch (e) {
        error.value = toApiError(e).message;
    } finally {
        busy.value = false;
    }
}

watch(() => [props.slug, auth.user?.uuid], load, { immediate: true });
</script>

<template>
    <div v-if="state" class="flex flex-wrap items-center gap-3">
        <BaseButton
            v-if="!state.is_own && (state.follow_enabled || state.is_following)"
            :variant="state.is_following ? 'secondary' : 'primary'"
            :loading="busy"
            :aria-pressed="state.is_following"
            @click="toggle"
        >
            {{ state.is_following ? t('community.following') : t('community.follow') }}
        </BaseButton>
        <span class="text-[15px] text-ink-soft">{{ plural(state.followers_count, 'followers') }}</span>
        <p v-if="error" role="alert" class="m-0 w-full text-kalyna">{{ error }}</p>
    </div>
</template>
