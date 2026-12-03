<script setup lang="ts">
import { computed, inject, ref } from 'vue';
import { Button } from '@lunarphp/panel';
import type { BlockField } from './types';

type MediaItem = { id: number; url: string; original_url?: string; name: string };
type MediaContext = {
    media: Record<number, MediaItem>;
    uploadUrl?: string;
    pickerUrl?: string | null;
    libraryUploadUrl?: string | null;
};

const props = defineProps<{
    field: BlockField;
    modelValue?: unknown;
    invalid?: boolean;
}>();

const emit = defineEmits<{ 'update:modelValue': [value: number | null] }>();

// Provided by the page form: the shared id → preview map plus the upload endpoints.
const context = inject<MediaContext>('contentMedia', { media: {} });

// The media add-on is optional: its picker is resolved by name at runtime.
const MediaPicker = window.LunarPanel.resolveExtensionComponent?.('media::MediaPicker');
const canPick = computed(() => !!MediaPicker && !!context.pickerUrl && !!context.libraryUploadUrl);
const pickerOpen = ref(false);

const id = computed(() => (typeof props.modelValue === 'number' ? props.modelValue : null));
const current = computed(() => (id.value ? context.media[id.value] : null));
const missing = computed(() => !!id.value && !current.value);

const onPick = (items: { id: number; url: string | null; original_url: string; name: string }[]): void => {
    const item = items[0];

    if (!item) {
        return;
    }

    context.media[item.id] = { id: item.id, url: item.url ?? item.original_url, original_url: item.original_url, name: item.name };
    emit('update:modelValue', item.id);
};

const fileInput = ref<HTMLInputElement | null>(null);
const uploading = ref(false);
const uploadError = ref('');

const xsrfToken = (): string => {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
};

const upload = async (event: Event): Promise<void> => {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];

    if (!file || !context.uploadUrl) {
        return;
    }

    uploading.value = true;
    uploadError.value = '';

    const body = new FormData();
    body.append('file', file);

    try {
        const response = await fetch(context.uploadUrl, {
            method: 'POST',
            headers: { 'X-XSRF-TOKEN': xsrfToken(), 'X-Requested-With': 'XMLHttpRequest' },
            body,
        });

        if (!response.ok) {
            throw new Error(`Upload failed (${response.status})`);
        }

        const media = await response.json();
        context.media[media.id] = media;
        emit('update:modelValue', media.id);
    } catch (e) {
        uploadError.value = e instanceof Error ? e.message : 'Upload failed';
    } finally {
        uploading.value = false;
        input.value = '';
    }
};
</script>

<template>
    <div class="space-y-2" :class="{ 'content-pages-invalid': invalid }">
        <div v-if="current" class="flex items-center gap-3">
            <img :src="current.url" alt="" class="h-16 w-16 rounded-md object-cover border border-line" />
            <span class="text-[12px] text-ink-500 truncate">{{ current.name }}</span>
            <button type="button" class="text-[11px] text-ink-500 hover:text-danger" @click="emit('update:modelValue', null)">
                Remove
            </button>
        </div>

        <p v-if="missing" class="rounded-md border border-danger px-3 py-2 text-[12px] text-danger">
            File missing: it was deleted. Choose or upload a replacement.
        </p>

        <div class="flex items-center gap-2 flex-wrap">
            <template v-if="canPick">
                <Button icon="image" @click="pickerOpen = true">Choose from library</Button>
                <component
                    :is="MediaPicker"
                    v-model:open="pickerOpen"
                    :picker-url="context.pickerUrl"
                    :upload-url="context.libraryUploadUrl"
                    @select="onPick"
                />
            </template>

            <template v-if="context.uploadUrl">
                <input ref="fileInput" type="file" accept="image/*" class="hidden" :disabled="uploading" @change="upload" />
                <Button :icon="uploading ? 'refresh' : 'upload'" :disabled="uploading" @click="fileInput?.click()">
                    {{ uploading ? 'Uploading…' : current ? 'Replace' : 'Upload' }}
                </Button>
            </template>
            <p v-else-if="!canPick" class="text-[11px] text-ink-400">Save the page first — uploads need a page to attach to.</p>
        </div>
        <p v-if="uploadError" class="text-[11px] text-danger">{{ uploadError }}</p>
    </div>
</template>
