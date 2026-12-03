<script setup lang="ts">
import { twMerge } from 'tailwind-merge';

const model = defineModel<string | null>({ default: null });

const props = defineProps<{
    id?: string;
    options: { value: string; label: string }[];
    /** Label of the empty option; without it the select has no empty option */
    emptyLabel?: string;
    disabled?: boolean;
    class?: string;
}>();

function update(event: Event) {
    const value = (event.target as HTMLSelectElement).value;
    model.value = value === '' ? null : value;
}
</script>

<template>
    <select
        :id="props.id"
        :value="model ?? ''"
        :disabled="props.disabled"
        :class="
            twMerge(
                'block w-full h-9 rounded-md border border-input-border bg-input-background px-3 py-1 text-base sm:text-sm text-text-primary shadow-sm focus:border-transparent focus:ring-2 focus:ring-ring disabled:opacity-50',
                props.class
            )
        "
        @change="update">
        <option v-if="props.emptyLabel !== undefined" value="">{{ props.emptyLabel }}</option>
        <option v-for="option in props.options" :key="option.value" :value="option.value">
            {{ option.label }}
        </option>
    </select>
</template>
