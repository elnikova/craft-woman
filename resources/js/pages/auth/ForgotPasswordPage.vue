<script setup lang="ts">
import { nextTick, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AuthShell from '@/components/auth/AuthShell.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import { authApi } from '@/api/auth';
import { toApiError } from '@/api/http';
import { useAuthStore } from '@/stores/auth';

const { t } = useI18n();
const auth = useAuthStore();

const email = ref(auth.takeEmailDraft());
const submitting = ref(false);
const sent = ref(false);
const emailError = ref('');
const formError = ref('');

const form = ref<HTMLFormElement | null>(null);
const errorSummary = ref<HTMLElement | null>(null);
const confirmation = ref<HTMLElement | null>(null);

async function submit() {
    if (submitting.value) return;
    submitting.value = true;
    emailError.value = '';
    formError.value = '';
    try {
        await authApi.forgotPassword(email.value);
        sent.value = true;
        await nextTick();
        confirmation.value?.focus();
    } catch (e) {
        const err = toApiError(e);
        emailError.value = err.fields.email ?? '';
        formError.value = emailError.value ? '' : err.message;
        await nextTick();
        if (emailError.value) form.value?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus();
        else errorSummary.value?.focus();
    } finally {
        submitting.value = false;
    }
}

async function editAddress() {
    sent.value = false;
    await nextTick();
    form.value?.querySelector('input')?.focus();
}
</script>

<template>
    <AuthShell :title="sent ? t('auth.linkSentTitle') : t('auth.forgotTitle')" :lead="sent ? undefined : t('auth.forgotLead')">
        <div v-if="sent" class="mt-6 flex flex-col gap-5">
            <!-- Neutral on purpose: never says whether the account exists -->
            <div
                ref="confirmation"
                tabindex="-1"
                role="status"
                class="rounded-[10px] bg-[#E6F0DC] px-4 py-3.5 text-[15px] leading-normal break-words text-[#2F4A1C]"
            >
                <p class="m-0">{{ t('auth.linkSent', { email }) }}</p>
                <p class="mt-2 mb-0">{{ t('auth.linkSentNote') }}</p>
            </div>
            <BaseButton variant="secondary" size="lg" block @click="editAddress">{{ t('auth.sendAgain') }}</BaseButton>
        </div>

        <template v-else>
            <div
                v-if="formError"
                ref="errorSummary"
                tabindex="-1"
                role="alert"
                class="mt-6 rounded-[10px] border border-kalyna/30 bg-kalyna/5 px-3.5 py-3 text-sm text-kalyna"
            >
                {{ formError }}
            </div>

            <form ref="form" class="mt-6 flex flex-col gap-[18px]" novalidate @submit.prevent="submit">
                <BaseInput
                    v-model="email"
                    :label="t('auth.email')"
                    type="email"
                    autocomplete="email"
                    :placeholder="t('auth.emailPlaceholder')"
                    required
                    :error="emailError"
                />
                <BaseButton type="submit" size="lg" block :loading="submitting">
                    {{ submitting ? t('auth.sendingLink') : t('auth.sendLink') }}
                </BaseButton>
            </form>
        </template>

        <p class="mt-6 mb-0 text-center text-[15px]">
            <RouterLink :to="{ name: 'login' }" class="text-plum hover:text-violet">{{ t('auth.backToSignIn') }}</RouterLink>
        </p>
    </AuthShell>
</template>
