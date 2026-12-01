<script setup lang="ts">
import { computed, onBeforeUnmount, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import BaseTextarea from '@/components/ui/BaseTextarea.vue';
import { communityApi } from '@/api/community';
import { toApiError, type FieldErrors } from '@/api/http';
import type { Post } from '@/types/community';
import type { Product } from '@/types/product';

/**
 * Write a new post or edit an existing one. New posts send their photos with the text;
 * on an existing post photos are added and removed one by one.
 */
const props = defineProps<{ post?: Post | null; products: Product[]; maxImages: number }>();
const emit = defineEmits<{ saved: [post: Post]; cancel: [] }>();
const { t } = useI18n();
const fileId = useId();

const body = ref<string | null>(props.post?.body ?? '');
const link = ref<string | null>(props.post?.link_url ?? '');
const productUuid = ref<string>(props.post?.product_uuid ?? '');
const files = ref<{ file: File; url: string }[]>([]);
const current = ref<Post | null>(props.post ?? null);
const saving = ref(false);
const imageBusy = ref(false);
const errors = ref<FieldErrors>({});
const error = ref('');

const imageCount = computed(() => (current.value?.images.length ?? 0) + files.value.length);
const canAddImages = computed(() => imageCount.value < props.maxImages);

function pick(e: Event) {
    const input = e.target as HTMLInputElement;
    const chosen = Array.from(input.files ?? []).slice(0, props.maxImages - imageCount.value);
    input.value = '';
    if (current.value) {
        chosen.forEach(upload);
        return;
    }
    files.value.push(...chosen.map((file) => ({ file, url: URL.createObjectURL(file) })));
}

function dropNew(i: number) {
    const [removed] = files.value.splice(i, 1);
    if (removed) URL.revokeObjectURL(removed.url);
}

async function upload(file: File) {
    if (!current.value) return;
    imageBusy.value = true;
    try {
        current.value = await communityApi.addImage(current.value.uuid, file);
    } catch (e) {
        error.value = toApiError(e).message;
    } finally {
        imageBusy.value = false;
    }
}

async function removeImage(uuid: string) {
    if (!current.value) return;
    imageBusy.value = true;
    try {
        current.value = await communityApi.removeImage(current.value.uuid, uuid);
    } catch (e) {
        error.value = toApiError(e).message;
    } finally {
        imageBusy.value = false;
    }
}

async function save() {
    errors.value = {};
    error.value = '';
    if (!body.value?.trim()) {
        errors.value = { body: t('studioPosts.bodyRequired') };
        return;
    }
    saving.value = true;
    const payload = { body: body.value.trim(), link_url: link.value?.trim() || null, product_uuid: productUuid.value || null };
    try {
        const saved = current.value
            ? await communityApi.update(current.value.uuid, payload)
            : await communityApi.create(payload, files.value.map((f) => f.file));
        files.value.forEach((f) => URL.revokeObjectURL(f.url));
        files.value = [];
        emit('saved', saved);
        if (!props.post) {
            body.value = '';
            link.value = '';
            productUuid.value = '';
        }
    } catch (e) {
        const err = toApiError(e);
        errors.value = err.fields;
        error.value = Object.keys(err.fields).length ? '' : err.message;
    } finally {
        saving.value = false;
    }
}

onBeforeUnmount(() => files.value.forEach((f) => URL.revokeObjectURL(f.url)));
</script>

<template>
    <form class="flex flex-col gap-5" novalidate @submit.prevent="save">
        <BaseTextarea v-model="body" :label="t('studioPosts.body')" :placeholder="t('studioPosts.bodyPlaceholder')" :rows="5" :maxlength="5000" :error="errors.body" required />

        <div class="flex flex-col gap-2">
            <span class="text-[15px] font-semibold text-ink">{{ t('studioPosts.photos', { max: maxImages }) }}</span>
            <ul class="m-0 flex list-none flex-wrap gap-3 p-0">
                <li v-for="img in current?.images ?? []" :key="img.uuid" class="relative">
                    <img :src="img.url" alt="" class="h-24 w-24 rounded-[12px] object-cover" />
                    <button
                        type="button"
                        class="absolute -top-2 -right-2 grid h-8 w-8 place-items-center rounded-full bg-white text-plum shadow"
                        :aria-label="t('studioPosts.removePhoto')"
                        :disabled="imageBusy"
                        @click="removeImage(img.uuid)"
                    >✕</button>
                </li>
                <li v-for="(f, i) in files" :key="f.url" class="relative">
                    <img :src="f.url" alt="" class="h-24 w-24 rounded-[12px] object-cover" />
                    <button type="button" class="absolute -top-2 -right-2 grid h-8 w-8 place-items-center rounded-full bg-white text-plum shadow" :aria-label="t('studioPosts.removePhoto')" @click="dropNew(i)">✕</button>
                </li>
                <li v-if="canAddImages">
                    <label :for="fileId" class="grid h-24 w-24 cursor-pointer place-items-center rounded-[12px] border-2 border-dashed border-line-strong text-center text-sm text-plum hover:border-plum focus-within:outline-2 focus-within:outline-violet">
                        <span>{{ imageBusy ? t('common.loading') : t('studioPosts.addPhoto') }}</span>
                        <input :id="fileId" type="file" accept="image/jpeg,image/png,image/webp" multiple class="sr-only" :disabled="imageBusy" @change="pick" />
                    </label>
                </li>
            </ul>
            <p v-if="errors.images || errors['images.0']" class="m-0 text-[15px] text-kalyna">{{ errors.images || errors['images.0'] }}</p>
        </div>

        <BaseInput v-model="link" type="url" :label="t('studioPosts.link')" :hint="t('studioPosts.linkHint')" placeholder="https://" :error="errors.link_url" />

        <div class="flex flex-col gap-2">
            <label :for="`${fileId}-product`" class="text-[15px] font-semibold text-ink">{{ t('studioPosts.product') }}</label>
            <select :id="`${fileId}-product`" v-model="productUuid" class="h-12 rounded-control border-[1.5px] border-line-strong bg-white px-4 text-base">
                <option value="">{{ t('studioPosts.noProduct') }}</option>
                <option v-for="p in products" :key="p.uuid" :value="p.uuid">{{ p.name }}</option>
            </select>
            <p v-if="errors.product_uuid" class="m-0 text-[15px] text-kalyna">{{ errors.product_uuid }}</p>
        </div>

        <p v-if="error" role="alert" class="m-0 rounded-[10px] border border-kalyna/30 bg-kalyna/5 px-4 py-3 text-kalyna">{{ error }}</p>
        <div class="flex flex-wrap gap-3">
            <BaseButton type="submit" :loading="saving">{{ post ? t('studioPosts.save') : t('studioPosts.publish') }}</BaseButton>
            <BaseButton v-if="post" variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
        </div>
    </form>
</template>
