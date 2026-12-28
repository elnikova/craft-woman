<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute } from 'vue-router';
import AuthShell from '@/components/auth/AuthShell.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import { authApi } from '@/api/auth';
import { toApiError } from '@/api/http';
import { useAuthStore } from '@/stores/auth';

const { t } = useI18n();
const route = useRoute();
const auth = useAuthStore();

const state = ref<'checking' | 'done' | 'invalid' | 'failed'>('checking');
/** Why the check itself didn't happen (network, rate limit): the link may still be good */
const failure = ref('');

const title = computed(
    () =>
        ({
            checking: t('verifyEmail.checkingTitle'),
            done: t('verifyEmail.doneTitle'),
            invalid: t('auth.linkInvalidTitle'),
            failed: t('verifyEmail.failedTitle'),
        })[state.value],
);

const fromQuery = (value: unknown) => (typeof value === 'string' ? value : '');

async function verify() {
    state.value = 'checking';
    try {
        await authApi.verifyEmail({
            user: fromQuery(route.query.user),
            expires: fromQuery(route.query.expires),
            signature: fromQuery(route.query.signature),
        });
    } catch (e) {
        const err = toApiError(e);
        state.value = Object.keys(err.fields).length ? 'invalid' : 'failed';
        failure.value = err.message;
        return;
    }
    state.value = 'done';
    // The link may belong to another account than the one signed in here, so ask the server
    if (auth.isAuthenticated) {
        try {
            auth.setUser(await authApi.me());
        } catch {
            /* the address is confirmed anyway; the reminder goes away on the next visit */
        }
    }
}

onMounted(verify);
</script>

<template>
    <AuthShell :title="title">
        <div class="mt-6 flex flex-col gap-5">
            <p role="status" class="m-0 text-[17px] text-ink-muted" :class="{ 'sr-only': state !== 'checking' && state !== 'done' }">
                {{ state === 'checking' ? t('verifyEmail.checking') : state === 'done' ? t('verifyEmail.done') : '' }}
            </p>
            <div
                v-if="state === 'invalid' || state === 'failed'"
                role="alert"
                class="rounded-[10px] border border-kalyna/30 bg-kalyna/5 px-4 py-3.5 text-[15px] leading-normal text-kalyna"
            >
                {{ state === 'invalid' ? t('verifyEmail.invalid') : failure }}
            </div>

            <BaseButton v-if="state === 'failed'" size="lg" block @click="verify">{{ t('verifyEmail.retry') }}</BaseButton>
            <!-- A guest is sent to sign-in first and then to the account, where a new link can be requested -->
            <BaseButton v-else-if="state !== 'checking'" :to="{ name: 'account' }" size="lg" block>{{ t('verifyEmail.toAccount') }}</BaseButton>
        </div>
    </AuthShell>
</template>
