<script setup lang="ts">
import type { Component } from 'vue';

const props = defineProps<{
    icon: Component;
    title: string;
    description?: string;
}>();
</script>

<template>
    <div class="flex flex-col items-center text-center py-16 sm:py-24 px-4">
        <div
            class="flex items-center justify-center size-16 rounded-full border border-card-border bg-card-background mb-4">
            <component :is="props.icon" class="size-7 text-icon-default" aria-hidden="true" />
        </div>
        <h3 class="text-text-primary font-semibold">{{ props.title }}</h3>
        <p v-if="props.description" class="text-sm text-text-secondary mt-1 max-w-md">
            {{ props.description }}
        </p>
        <div class="mt-5 flex flex-wrap justify-center gap-2">
            <slot></slot>
        </div>
    </div>
</template>
