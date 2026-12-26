<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import AppLogo from '@/components/layout/AppLogo.vue';
import OrnamentBand from '@/components/ornament/OrnamentBand.vue';
import StarOrnament from '@/components/ornament/StarOrnament.vue';

/** Page frame shared by sign-in, registration and password reset: heading and form on one side, brand panel on the other */
defineProps<{ title: string; lead?: string }>();

const { t } = useI18n();
</script>

<template>
    <div class="flex min-h-screen flex-wrap">
        <!-- Form -->
        <main class="flex min-w-0 flex-[1_1_520px] flex-col px-6 pt-8 pb-12 md:px-10">
            <AppLogo class="self-start" />

            <div class="flex flex-1 items-center justify-center pt-10">
                <div class="w-full max-w-[420px]">
                    <h1 class="font-flair m-0 text-[40px] leading-tight font-bold tracking-[-0.015em] text-plum">{{ title }}</h1>
                    <p v-if="lead" class="mt-2.5 mb-0 text-[17px] text-ink-muted">{{ lead }}</p>

                    <slot />
                </div>
            </div>
        </main>

        <!-- Brand panel -->
        <aside class="tx-knit relative flex min-h-[360px] flex-[1_1_480px] items-end overflow-hidden bg-lavender-100 p-10 md:p-14">
            <OrnamentBand start="tree" class="!absolute inset-x-0 top-0" />
            <StarOrnament :size="260" class="absolute top-[140px] right-14 hidden md:block" />
            <div class="relative max-w-[440px]">
                <p class="font-flair m-0 text-[34px] leading-tight font-semibold text-plum">
                    {{ t('auth.brand') }}
                </p>
                <p class="mt-4 mb-0 text-base text-ink-soft">{{ t('auth.brandNote') }}</p>
            </div>
        </aside>
    </div>
</template>
