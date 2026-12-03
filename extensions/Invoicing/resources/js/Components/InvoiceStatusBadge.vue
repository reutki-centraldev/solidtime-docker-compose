<script setup lang="ts">
import { computed } from 'vue';
import type { InvoiceStatus } from '../lib/api';
import { statusLabels } from '../lib/format';

const props = defineProps<{
    status: InvoiceStatus;
}>();

const classes = computed(() => {
    switch (props.status) {
        case 'paid':
            return 'text-green-500 border-green-500/40 bg-green-500/10';
        case 'sent':
            return 'text-sky-500 border-sky-500/40 bg-sky-500/10';
        case 'cancelled':
            return 'text-red-400 border-red-400/40 bg-red-400/10 line-through';
        default:
            return 'text-text-secondary border-input-border bg-tertiary';
    }
});
</script>

<template>
    <span
        :class="classes"
        class="inline-flex items-center gap-1.5 rounded-md border px-2 py-0.5 text-xs font-medium whitespace-nowrap">
        <span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>
        {{ statusLabels[props.status] }}
    </span>
</template>
