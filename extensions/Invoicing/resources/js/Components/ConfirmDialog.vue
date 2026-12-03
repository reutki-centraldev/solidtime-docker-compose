<script setup lang="ts">
import DialogModal from '@/packages/ui/src/DialogModal.vue';
import SecondaryButton from '@/packages/ui/src/Buttons/SecondaryButton.vue';
import DangerButton from '@/packages/ui/src/Buttons/DangerButton.vue';
import PrimaryButton from '@/packages/ui/src/Buttons/PrimaryButton.vue';

const show = defineModel<boolean>('show', { default: false });

const props = withDefaults(
    defineProps<{
        title: string;
        confirmLabel: string;
        danger?: boolean;
    }>(),
    { danger: false }
);

const emit = defineEmits<{
    confirm: [];
}>();

function confirm() {
    show.value = false;
    emit('confirm');
}
</script>

<template>
    <DialogModal :show="show" max-width="lg" closeable @close="show = false">
        <template #title>{{ props.title }}</template>
        <template #content>
            <slot></slot>
        </template>
        <template #footer>
            <SecondaryButton @click="show = false">Cancel</SecondaryButton>
            <DangerButton v-if="props.danger" class="ms-3" @click="confirm">
                {{ props.confirmLabel }}
            </DangerButton>
            <PrimaryButton v-else type="button" class="ms-3" @click="confirm">
                {{ props.confirmLabel }}
            </PrimaryButton>
        </template>
    </DialogModal>
</template>
