<script setup lang="ts">
import { computed, nextTick, onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import AuthShell from '@/components/auth/AuthShell.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import { authApi } from '@/api/auth';
import { toApiError, type FieldErrors } from '@/api/http';
import { useAuthStore } from '@/stores/auth';

const { t } = useI18n();
const route = useRoute();
const router = useRouter();
const auth = useAuthStore();

const fromQuery = (value: unknown) => (typeof value === 'string' ? value : '');

const form = reactive({
    token: fromQuery(route.query.token),
    email: fromQuery(route.query.email),
    password: '',
    password_confirmation: '',
});

/** Why the form can't be used: the link lacks data, or the server refused it */
const linkProblem = ref<'incomplete' | 'invalid' | null>(form.token && form.email ? null : 'incomplete');
const linkProblemText = computed(() => (linkProblem.value === 'invalid' ? t('auth.linkInvalid') : t('auth.linkIncomplete')));

const submitting = ref(false);
const errors = ref<FieldErrors>({});
const formError = ref('');

const formElement = ref<HTMLFormElement | null>(null);
const errorSummary = ref<HTMLElement | null>(null);
const linkAlert = ref<HTMLElement | null>(null);

// The token works like a password: keep it out of the address bar, history and screenshots
onMounted(() => {
    if (Object.keys(route.query).length) void router.replace({ query: {} });
});

async function submit() {
    if (submitting.value) return;
    submitting.value = true;
    errors.value = {};
    formError.value = '';
    try {
        await authApi.resetPassword({ ...form });
        // The server has ended every session; without this guestOnly would send the visitor from login to home
        auth.clearUser();
        auth.emailDraft = form.email;
        await router.push({ name: 'login', query: { reset: '1' } });
    } catch (e) {
        const err = toApiError(e);
        // The e-mail also comes from the link, so an error there can't be fixed in this form
        if (err.fields.token || err.fields.email) {
            linkProblem.value = 'invalid';
        } else {
            errors.value = err.fields;
            formError.value = err.fields.password || err.fields.password_confirmation ? '' : err.message;
        }
        await nextTick();
        if (linkProblem.value) linkAlert.value?.focus();
        else if (formError.value) errorSummary.value?.focus();
        else formElement.value?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus();
    } finally {
        submitting.value = false;
    }
}
</script>

<template>
    <AuthShell
        :title="linkProblem ? t('auth.linkInvalidTitle') : t('auth.resetTitle')"
        :lead="linkProblem ? undefined : t('auth.resetLead')"
    >
        <div v-if="linkProblem" class="mt-6 flex flex-col gap-5">
            <div
                ref="linkAlert"
                tabindex="-1"
                role="alert"
                class="rounded-[10px] border border-kalyna/30 bg-kalyna/5 px-4 py-3.5 text-[15px] leading-normal text-kalyna"
            >
                {{ linkProblemText }}
            </div>
            <BaseButton :to="{ name: 'forgot-password' }" size="lg" block @click="auth.emailDraft = form.email">
                {{ t('auth.requestNewLink') }}
            </BaseButton>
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

            <form ref="formElement" class="mt-6 flex flex-col gap-[18px]" novalidate @submit.prevent="submit">
                <p class="m-0 rounded-[10px] bg-lavender-50 px-3.5 py-3 text-[15px] break-words text-ink">
                    {{ t('auth.resetAccount') }}: <strong class="font-semibold">{{ form.email }}</strong>
                </p>
                <!-- Tells password managers which account the new password belongs to -->
                <input type="email" autocomplete="username" :value="form.email" readonly hidden />

                <BaseInput
                    v-model="form.password"
                    :label="t('auth.newPassword')"
                    type="password"
                    autocomplete="new-password"
                    :hint="t('auth.passwordHint')"
                    required
                    :error="errors.password"
                />
                <BaseInput
                    v-model="form.password_confirmation"
                    :label="t('auth.newPasswordRepeat')"
                    type="password"
                    autocomplete="new-password"
                    required
                    :error="errors.password_confirmation"
                />
                <BaseButton type="submit" size="lg" block :loading="submitting">
                    {{ submitting ? t('auth.savingPassword') : t('auth.savePassword') }}
                </BaseButton>
            </form>
        </template>

        <p class="mt-6 mb-0 text-center text-[15px]">
            <RouterLink :to="{ name: 'login' }" class="text-plum hover:text-violet">{{ t('auth.backToSignIn') }}</RouterLink>
        </p>
    </AuthShell>
</template>
