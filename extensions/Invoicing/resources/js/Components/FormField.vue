<script setup lang="ts">
import InputLabel from '@/packages/ui/src/Input/InputLabel.vue';

const props = defineProps<{
    id: string;
    label: string;
    hint?: string;
    error?: string | null;
    class?: string;
}>();
</script>

<template>
    <div :class="props.class">
        <InputLabel :for="props.id" :value="props.label" class="mb-1.5" />
        <slot
            :described-by="
                props.error ? `${props.id}-error` : props.hint ? `${props.id}-hint` : undefined
            "></slot>
        <p v-if="props.error" :id="`${props.id}-error`" class="mt-1 text-sm text-red-400">
            {{ props.error }}
        </p>
        <p v-else-if="props.hint" :id="`${props.id}-hint`" class="mt-1 text-xs text-text-tertiary">
            {{ props.hint }}
        </p>
    </div>
</template>
