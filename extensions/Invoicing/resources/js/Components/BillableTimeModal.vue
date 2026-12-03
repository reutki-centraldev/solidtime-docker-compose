<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { ExclamationTriangleIcon } from '@heroicons/vue/20/solid';
import { ClockIcon } from '@heroicons/vue/24/outline';
import DialogModal from '@/packages/ui/src/DialogModal.vue';
import SecondaryButton from '@/packages/ui/src/Buttons/SecondaryButton.vue';
import PrimaryButton from '@/packages/ui/src/Buttons/PrimaryButton.vue';
import { useClientsQuery } from '@/utils/useClientsQuery';
import { useProjectsQuery } from '@/utils/useProjectsQuery';
import FormField from './FormField.vue';
import NativeSelect from './NativeSelect.vue';
import DateInput from './DateInput.vue';
import {
    invoicingApi,
    type BillableTime,
    type BillableTimeLine,
    type InvoiceTimeGrouping,
} from '../lib/api';
import { organizationId } from '../lib/queries';
import { formatHoursMinutes, lineTotal, useInvoiceFormatting } from '../lib/format';
import { submitForm, type FieldErrors } from '../lib/errors';

const show = defineModel<boolean>('show', { default: false });

const props = defineProps<{
    clientId: string | null;
    recipientName: string | null;
    currency: string;
    periodStart: string | null;
    periodEnd: string | null;
    /** Time entries that are already on lines of the invoice being edited */
    usedTimeEntryIds: string[];
}>();

const emit = defineEmits<{
    add: [lines: BillableTimeLine[], period: { start: string; end: string }];
}>();

const { clients } = useClientsQuery();
const { projects } = useProjectsQuery();
const { money } = useInvoiceFormatting();

function lastMonth(): { start: string; end: string } {
    const now = new Date();
    const first = new Date(now.getFullYear(), now.getMonth() - 1, 1);
    const last = new Date(now.getFullYear(), now.getMonth(), 0);
    const ymd = (date: Date) =>
        `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
    return { start: ymd(first), end: ymd(last) };
}

const start = ref<string | null>(null);
const end = ref<string | null>(null);
const client = ref<string | null>(null);
const group = ref<string | null>('project');
const result = ref<BillableTime | null>(null);
const selected = ref<Set<number>>(new Set());
const loading = ref(false);
const errors = ref<FieldErrors>({});

watch(show, (visible) => {
    if (visible) {
        const fallback = lastMonth();
        start.value = props.periodStart ?? fallback.start;
        end.value = props.periodEnd ?? fallback.end;
        client.value = props.clientId;
        result.value = null;
        selected.value = new Set();
        errors.value = {};
        load();
    }
});

const groupOptions = [
    { value: 'project', label: 'One line per project' },
    { value: 'project_task', label: 'One line per project and task' },
    { value: 'member', label: 'One line per member' },
    { value: 'time_entry', label: 'One line per time entry' },
];

const clientOptions = computed(() =>
    clients.value.map((item) => ({ value: item.id, label: item.name }))
);
const projectColors = computed(
    () => new Map(projects.value.map((project) => [project.id, project.color]))
);

/** Lines without time entries that are already on the invoice being edited */
const lines = computed(() => {
    const used = new Set(props.usedTimeEntryIds);
    return (result.value?.entries ?? []).filter(
        (line) => !line.time_entry_ids.some((id) => used.has(id))
    );
});

async function load() {
    if (!start.value || !end.value) {
        return;
    }
    loading.value = true;
    const response = await submitForm(
        () =>
            invoicingApi.getBillableTime(organizationId(), {
                start: start.value!,
                end: end.value!,
                client_id: client.value,
                group: (group.value ?? 'project') as InvoiceTimeGrouping,
            }),
        errors
    );
    loading.value = false;
    if (response) {
        result.value = response;
        selected.value = new Set(lines.value.map((_, index) => index));
    }
}

function toggle(index: number) {
    const next = new Set(selected.value);
    if (next.has(index)) {
        next.delete(index);
    } else {
        next.add(index);
    }
    selected.value = next;
}

const allSelected = computed(
    () => lines.value.length > 0 && selected.value.size === lines.value.length
);
function toggleAll() {
    selected.value = allSelected.value ? new Set() : new Set(lines.value.map((_, index) => index));
}

const selectedLines = computed(() => lines.value.filter((_, index) => selected.value.has(index)));
const selectedTotal = computed(() =>
    selectedLines.value.reduce((sum, line) => sum + lineTotal(line.unit_price, line.quantity), 0)
);
const selectedSeconds = computed(() =>
    selectedLines.value.reduce((sum, line) => sum + line.seconds, 0)
);

function add() {
    if (selectedLines.value.length === 0 || !start.value || !end.value) {
        return;
    }
    emit('add', selectedLines.value, { start: start.value, end: end.value });
    show.value = false;
}
</script>

<template>
    <DialogModal :show="show" max-width="2xl" closeable @close="show = false" @submit="add">
        <template #title>
            Billable time<span v-if="props.recipientName" class="text-text-secondary font-normal">
                · {{ props.recipientName }}</span
            >
        </template>
        <template #content>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-end">
                <FormField id="billable_start" label="From" :error="errors.start">
                    <DateInput v-model="start" />
                </FormField>
                <FormField id="billable_end" label="To" :error="errors.end">
                    <DateInput v-model="end" />
                </FormField>
                <FormField id="billable_client" label="Client" :error="errors.client_id">
                    <NativeSelect
                        id="billable_client"
                        v-model="client"
                        :options="clientOptions"
                        empty-label="All clients" />
                </FormField>
                <FormField id="billable_group" label="Lines" :error="errors.group">
                    <NativeSelect id="billable_group" v-model="group" :options="groupOptions" />
                </FormField>
            </div>
            <div class="flex justify-end mt-3">
                <SecondaryButton size="small" :loading="loading" @click="load"
                    >Show billable time</SecondaryButton
                >
            </div>

            <div
                v-for="warning in result?.warnings ?? []"
                :key="warning.key"
                role="status"
                class="mt-4 flex items-start gap-2 rounded-md border border-amber-500/40 bg-amber-500/10 p-3 text-sm text-text-primary">
                <ExclamationTriangleIcon
                    class="size-4 mt-0.5 shrink-0 text-amber-500"
                    aria-hidden="true" />
                <span
                    >{{ warning.message }} Set a billable rate on the project or member to bill
                    them.</span
                >
            </div>

            <div
                class="mt-4 rounded-lg border border-card-border overflow-hidden"
                aria-live="polite">
                <p v-if="loading" class="p-6 text-center text-text-secondary">
                    Loading billable time…
                </p>
                <div v-else-if="result && lines.length === 0" class="p-8 text-center">
                    <ClockIcon class="size-7 mx-auto text-icon-default" aria-hidden="true" />
                    <p class="mt-2 font-medium text-text-primary">
                        No billable time in this period
                    </p>
                    <p class="text-text-secondary">
                        Only stopped, billable time entries that are not on another invoice are
                        listed.
                    </p>
                </div>
                <table v-else-if="result" class="w-full text-sm">
                    <thead class="bg-row-heading-background text-xs text-text-secondary">
                        <tr>
                            <th scope="col" class="w-10 py-2 pl-3 text-left">
                                <input
                                    type="checkbox"
                                    class="rounded border-input-border bg-input-background text-accent-500 focus:ring-ring"
                                    :checked="allSelected"
                                    aria-label="Select all lines"
                                    @change="toggleAll" />
                            </th>
                            <th scope="col" class="py-2 px-2 text-left font-medium">Line</th>
                            <th scope="col" class="py-2 px-2 text-right font-medium">Hours</th>
                            <th scope="col" class="py-2 px-2 text-right font-medium">Rate</th>
                            <th scope="col" class="py-2 pr-3 pl-2 text-right font-medium">
                                Amount
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(line, index) in lines"
                            :key="index"
                            class="border-t border-row-separator cursor-pointer hover:bg-white/5"
                            @click="toggle(index)">
                            <td class="py-2 pl-3">
                                <input
                                    type="checkbox"
                                    class="rounded border-input-border bg-input-background text-accent-500 focus:ring-ring"
                                    :checked="selected.has(index)"
                                    :aria-label="`Add ${line.name}`"
                                    @click.stop
                                    @change="toggle(index)" />
                            </td>
                            <td class="py-2 px-2">
                                <div class="flex items-center gap-2">
                                    <span
                                        class="size-2 rounded-full shrink-0"
                                        :style="{
                                            backgroundColor:
                                                (line.project_id &&
                                                    projectColors.get(line.project_id)) ||
                                                'var(--theme-color-icon-default)',
                                        }"
                                        aria-hidden="true"></span>
                                    <span class="text-text-primary">{{ line.name }}</span>
                                </div>
                                <div
                                    v-if="line.description"
                                    class="text-xs text-text-secondary pl-4 truncate max-w-xs">
                                    {{ line.description }}
                                </div>
                            </td>
                            <td class="py-2 px-2 text-right tabular-nums text-text-secondary">
                                {{ formatHoursMinutes(line.seconds) }}
                            </td>
                            <td class="py-2 px-2 text-right tabular-nums text-text-secondary">
                                {{ money(line.unit_price, props.currency)
                                }}<span class="text-text-tertiary">/h</span>
                            </td>
                            <td
                                class="py-2 pr-3 pl-2 text-right tabular-nums font-medium text-text-primary">
                                {{
                                    money(lineTotal(line.unit_price, line.quantity), props.currency)
                                }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-if="result && lines.length > 0" class="mt-2 text-xs text-text-tertiary">
                Rates come from the time entries (project member, project, member or organization
                rate). Amounts are shown in the invoice currency.
            </p>
        </template>
        <template #footer>
            <span
                v-if="selectedLines.length > 0"
                class="mr-auto self-center text-sm text-text-secondary tabular-nums">
                {{ formatHoursMinutes(selectedSeconds) }} h ·
                {{ money(selectedTotal, props.currency) }}
            </span>
            <SecondaryButton @click="show = false">Cancel</SecondaryButton>
            <PrimaryButton
                class="ms-3"
                type="button"
                :disabled="selectedLines.length === 0"
                data-testid="billable_time_add"
                @click="add">
                <template v-if="selectedLines.length === 0">Add to invoice</template>
                <template v-else>
                    Add
                    {{ selectedLines.length === 1 ? '1 line' : `${selectedLines.length} lines` }}
                    to invoice
                </template>
            </PrimaryButton>
        </template>
    </DialogModal>
</template>
