<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { notificationsApi } from '@/api/notifications';
import { toApiError } from '@/api/http';
import type { NotificationChannel, NotificationPreference } from '@/types/notification';

const { t } = useI18n();
const prefs = ref<NotificationPreference[]>([]);
const loading = ref(true);
const error = ref('');
const savedType = ref<string | null>(null);

const optional = computed(() => prefs.value.filter((p) => !p.mandatory));
const channels: NotificationChannel[] = ['in_app', 'mail'];

async function load() {
    loading.value = true;
    try {
        prefs.value = await notificationsApi.preferences();
    } catch (e) {
        error.value = toApiError(e).message;
    } finally {
        loading.value = false;
    }
}

/** Saved on every change, like a switch */
async function toggle(p: NotificationPreference, channel: NotificationChannel) {
    const next = !p.channels[channel];
    p.channels[channel] = next;
    error.value = '';
    savedType.value = null;
    try {
        prefs.value = await notificationsApi.savePreferences({ [p.type]: { [channel]: next } });
        savedType.value = p.type;
    } catch (e) {
        p.channels[channel] = !next;
        error.value = toApiError(e).message;
    }
}

onMounted(load);
</script>

<template>
    <section id="notifications" aria-labelledby="notif-title" class="mt-6 scroll-mt-24 rounded-card border border-line bg-white p-6">
        <h2 id="notif-title" class="m-0 text-xl font-bold text-plum">{{ t('notifPrefs.title') }}</h2>
        <p class="mt-2 mb-0 max-w-[62ch] text-ink-muted">{{ t('notifPrefs.lead') }}</p>

        <div v-if="loading" class="mt-5 h-40 animate-pulse rounded-card bg-lavender-50" aria-busy="true" />
        <template v-else>
            <table class="mt-5 w-full border-collapse text-left">
                <caption class="sr-only">{{ t('notifPrefs.title') }}</caption>
                <thead>
                    <tr class="border-b border-line text-sm text-ink-muted">
                        <th scope="col" class="py-2 pr-4 font-semibold">{{ t('notifPrefs.event') }}</th>
                        <th v-for="c in channels" :key="c" scope="col" class="w-28 py-2 text-center font-semibold">{{ t(`notifPrefs.channel.${c}`) }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="p in optional" :key="p.type" class="border-b border-line">
                        <th scope="row" class="py-3 pr-4 text-[15px] font-normal text-ink">
                            {{ t(`notifPrefs.types.${p.type}`) }}
                            <span v-if="savedType === p.type" class="ml-2 text-sm text-ink-muted" role="status">{{ t('notifPrefs.saved') }}</span>
                        </th>
                        <td v-for="c in channels" :key="c" class="py-3 text-center">
                            <input
                                type="checkbox"
                                class="h-5 w-5 accent-plum"
                                :checked="p.channels[c]"
                                :aria-label="`${t(`notifPrefs.types.${p.type}`)}: ${t(`notifPrefs.channel.${c}`)}`"
                                @change="toggle(p, c)"
                            />
                        </td>
                    </tr>
                </tbody>
            </table>
            <p class="mt-4 mb-0 max-w-[62ch] text-[15px] text-ink-muted">{{ t('notifPrefs.mandatory') }}</p>
            <p v-if="error" role="alert" class="mt-3 mb-0 text-kalyna">{{ error }}</p>
        </template>
    </section>
</template>
