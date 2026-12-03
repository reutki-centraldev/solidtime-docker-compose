<script setup lang="ts">
import { computed, ref } from 'vue';
import { PhotoIcon } from '@heroicons/vue/24/outline';
import SecondaryButton from '@/packages/ui/src/Buttons/SecondaryButton.vue';
import { readFileAsDataUri } from '../lib/format';

/**
 * Logo upload. The model is `undefined` while the logo is unchanged, a data URI for a new logo and `null` to
 * remove it, which is what the API expects (`logo` omitted / base64 / null).
 */
const model = defineModel<string | null | undefined>({ default: undefined });

const props = defineProps<{
    id: string;
    currentUrl: string | null;
    disabled?: boolean;
    /** Shown when there is no logo */
    emptyText?: string;
}>();

const error = ref<string | null>(null);
const input = ref<HTMLInputElement | null>(null);

const previewUrl = computed(() => {
    if (model.value === null) {
        return null;
    }
    return model.value ?? props.currentUrl;
});

async function onFileChange(event: Event) {
    error.value = null;
    const file = (event.target as HTMLInputElement).files?.[0];
    if (!file) {
        return;
    }
    if (!['image/png', 'image/jpeg'].includes(file.type)) {
        error.value = 'Please choose a PNG or JPG image.';
        return;
    }
    if (file.size > 1024 * 1024) {
        error.value = 'The logo can be at most 1 MB.';
        return;
    }
    model.value = await readFileAsDataUri(file);
    if (input.value) {
        input.value.value = '';
    }
}
</script>

<template>
    <div class="flex items-center gap-4">
        <div
            class="flex items-center justify-center w-32 h-16 rounded-md border border-dashed border-input-border bg-input-background overflow-hidden shrink-0">
            <img
                v-if="previewUrl"
                :src="previewUrl"
                alt="Logo preview"
                class="max-h-full max-w-full object-contain" />
            <PhotoIcon v-else class="size-6 text-icon-default" aria-hidden="true" />
        </div>
        <div class="space-y-1.5">
            <div class="flex flex-wrap gap-2">
                <input
                    :id="props.id"
                    ref="input"
                    type="file"
                    accept="image/png,image/jpeg"
                    class="sr-only"
                    :disabled="props.disabled"
                    @change="onFileChange" />
                <SecondaryButton size="small" :disabled="props.disabled" @click="input?.click()">
                    {{ previewUrl ? 'Replace logo' : 'Upload logo' }}
                </SecondaryButton>
                <SecondaryButton
                    v-if="previewUrl"
                    size="small"
                    :disabled="props.disabled"
                    @click="model = null">
                    Remove
                </SecondaryButton>
            </div>
            <p v-if="error" class="text-sm text-red-400" role="alert">{{ error }}</p>
            <p v-else class="text-xs text-text-tertiary">
                {{
                    previewUrl
                        ? 'PNG or JPG, up to 1 MB.'
                        : (props.emptyText ?? 'PNG or JPG, up to 1 MB.')
                }}
            </p>
        </div>
    </div>
</template>
