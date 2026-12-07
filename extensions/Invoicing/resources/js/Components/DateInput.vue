<script setup lang="ts">
import { computed } from 'vue';
import DatePicker from '@/packages/ui/src/Input/DatePicker.vue';
import { getLocalizedDayJs, getLocalizedDayJsFromMinutes } from '@/packages/ui/src/utils/time';

/**
 * Date input for calendar dates (Y-m-d) on top of the core date picker, which works with timestamps.
 */
const model = defineModel<string | null>({ default: null });

const props = defineProps<{
    clearable?: boolean;
    disabled?: boolean;
}>();

const timestamp = computed<string | null>({
    get() {
        if (!model.value) {
            return null;
        }
        // Note: Noon avoids date shifts through the timezone conversion of the picker
        return getLocalizedDayJsFromMinutes(model.value, 12 * 60)
            .utc()
            .format();
    },
    set(value) {
        model.value = value ? getLocalizedDayJs(value).format('YYYY-MM-DD') : null;
    },
});
</script>

<template>
    <div
        :class="props.disabled ? 'pointer-events-none opacity-50' : ''"
        :aria-disabled="props.disabled ? 'true' : undefined">
        <DatePicker
            v-model="timestamp"
            :clearable="props.clearable"
            :tabindex="props.disabled ? '-1' : undefined"></DatePicker>
    </div>
</template>
