<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '@/components/ui/BaseButton.vue';
import { accountApi } from '@/api/account';
import { toApiError } from '@/api/http';
import { useAuthStore } from '@/stores/auth';

/** Reminder in the account until the e-mail address is confirmed */
const { t } = useI18n();
const auth = useAuthStore();

const visible = computed(() => auth.user !== null && !auth.user.email_verified);
/** Only these profiles still have to be sent for review */
const blocksReview = computed(() => ['draft', 'rejected'].includes(auth.user?.maker_status ?? ''));
const sending = ref(false);
const sent = ref(false);
const error = ref('');

// The messages are about the previous address
watch(
    () => auth.user?.email,
    () => {
        sent.value = false;
        error.value = '';
    },
);

async function resend() {
    if (sending.value) return;
    sending.value = true;
    sent.value = false;
    error.value = '';
    try {
        // If the address was confirmed in another tab, the updated user hides this notice
        auth.setUser(await accountApi.resendVerification());
        sent.value = true;
    } catch (e) {
        error.value = toApiError(e).message;
    } finally {
        sending.value = false;
    }
}
</script>

<template>
    <section v-if="visible" class="mb-8 max-w-[720px] rounded-card bg-lavender-50 p-6" aria-labelledby="verify-email-title">
        <h2 id="verify-email-title" class="m-0 text-xl font-bold text-plum">{{ t('verifyEmail.noticeTitle') }}</h2>
        <p class="mt-2 mb-0 text-[15px] break-words text-ink">{{ t('verifyEmail.noticeText', { email: auth.user?.email }) }}</p>
        <p v-if="blocksReview" class="mt-2 mb-0 text-[15px] text-ink">{{ t('verifyEmail.noticeStudio') }}</p>
        <div class="mt-4 flex flex-wrap items-center gap-4">
            <BaseButton variant="secondary" :loading="sending" @click="resend">{{ t('verifyEmail.resend') }}</BaseButton>
            <span role="status" class="text-[15px] text-ink-muted">{{ sent ? t('verifyEmail.sent') : '' }}</span>
        </div>
        <p v-if="error" role="alert" class="mt-3 mb-0 text-[15px] text-kalyna">{{ error }}</p>
    </section>
</template>
