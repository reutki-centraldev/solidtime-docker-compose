<script setup lang="ts">
import { computed, ref } from 'vue';
import { PlusIcon } from '@heroicons/vue/16/solid';
import {
    ArchiveBoxIcon,
    DocumentDuplicateIcon,
    DocumentPlusIcon,
    PencilSquareIcon,
    SparklesIcon,
    TrashIcon,
} from '@heroicons/vue/20/solid';
import { UsersIcon } from '@heroicons/vue/24/outline';
import { router } from '@inertiajs/vue3';
import SecondaryButton from '@/packages/ui/src/Buttons/SecondaryButton.vue';
import PrimaryButton from '@/packages/ui/src/Buttons/PrimaryButton.vue';
import MainContainer from '@/packages/ui/src/MainContainer.vue';
import TableHeading from '@/Components/Common/TableHeading.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/packages/ui/src';
import { useClientsQuery } from '@/utils/useClientsQuery';
import InvoicingShell from '../Components/InvoicingShell.vue';
import EmptyState from '../Components/EmptyState.vue';
import ConfirmDialog from '../Components/ConfirmDialog.vue';
import RecipientModal from '../Components/RecipientModal.vue';
import RowActionsButton from '../Components/RowActionsButton.vue';
import { useInvoiceRecipientsQuery, useInvoicingMutations } from '../lib/queries';
import { invoicingPermissions as can } from '../lib/permissions';
import type { InvoiceRecipient } from '../lib/api';
import { recipientHasTemplate } from '../lib/format';

const { recipients, isLoading, isError } = useInvoiceRecipientsQuery();
const { clients } = useClientsQuery();
const mutations = useInvoicingMutations();

const activeTab = ref<'active' | 'archived'>('active');
const shownRecipients = computed(() =>
    recipients.value
        .filter((recipient) => recipient.is_archived === (activeTab.value === 'archived'))
        .sort((a, b) => a.name.localeCompare(b.name))
);

const clientNames = computed(
    () => new Map(clients.value.map((client) => [client.id, client.name]))
);

function addressLine(recipient: InvoiceRecipient): string {
    return [
        recipient.address_line_1,
        [recipient.address_post_code, recipient.address_city].filter(Boolean).join(' '),
        recipient.address_country,
    ]
        .filter((part) => part !== null && part !== '')
        .join(', ');
}

const showModal = ref(false);
const editing = ref<InvoiceRecipient | null>(null);
function create() {
    editing.value = null;
    showModal.value = true;
}
function edit(recipient: InvoiceRecipient) {
    editing.value = recipient;
    showModal.value = true;
}

function toggleArchive(recipient: InvoiceRecipient) {
    mutations.updateRecipient(recipient.id, {
        name: recipient.name,
        is_archived: !recipient.is_archived,
    });
}

const pendingDelete = ref<InvoiceRecipient | null>(null);
const showDelete = ref(false);
function askDelete(recipient: InvoiceRecipient) {
    pendingDelete.value = recipient;
    showDelete.value = true;
}
async function confirmDelete() {
    if (pendingDelete.value) {
        await mutations.deleteRecipient(pendingDelete.value.id);
    }
}

const tabClass =
    'rounded-md px-2.5 border py-1 text-xs font-medium text-text-tertiary hover:text-text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring data-[state=active]:bg-tab-background data-[state=active]:border-input-border data-[state=active]:text-text-primary border-tab-border';
</script>

<template>
    <InvoicingShell title="Invoice Recipients">
        <template #actions>
            <SecondaryButton
                v-if="can.createRecipients()"
                :icon="PlusIcon"
                data-testid="create_recipient"
                @click="create"
                >Add Recipient</SecondaryButton
            >
        </template>

        <MainContainer class="py-3 border-b border-default-background-separator">
            <div role="group" aria-label="Filter recipients" class="flex gap-1">
                <button
                    type="button"
                    :aria-pressed="activeTab === 'active'"
                    :data-state="activeTab === 'active' ? 'active' : 'inactive'"
                    :class="tabClass"
                    @click="activeTab = 'active'">
                    Active
                </button>
                <button
                    type="button"
                    :aria-pressed="activeTab === 'archived'"
                    :data-state="activeTab === 'archived' ? 'active' : 'inactive'"
                    :class="tabClass"
                    @click="activeTab = 'archived'">
                    Archived
                </button>
            </div>
        </MainContainer>

        <div class="flow-root max-w-[100vw] overflow-x-auto">
            <div class="inline-block min-w-full align-middle">
                <div
                    role="table"
                    aria-label="Recipients"
                    data-testid="recipient_table"
                    class="grid min-w-full text-sm"
                    style="
                        grid-template-columns:
                            minmax(200px, 1fr) minmax(200px, 1.2fr)
                            160px 120px 100px 64px;
                    ">
                    <TableHeading>
                        <div
                            role="columnheader"
                            class="py-1.5 pr-3 text-left font-semibold text-text-primary pl-4 sm:pl-6 lg:pl-8 3xl:pl-12">
                            Name
                        </div>
                        <div
                            role="columnheader"
                            class="px-3 py-1.5 text-left font-semibold text-text-primary">
                            Address
                        </div>
                        <div
                            role="columnheader"
                            class="px-3 py-1.5 text-left font-semibold text-text-primary">
                            Client
                        </div>
                        <div
                            role="columnheader"
                            class="px-3 py-1.5 text-left font-semibold text-text-primary">
                            Template
                        </div>
                        <div
                            role="columnheader"
                            class="px-3 py-1.5 text-right font-semibold text-text-primary">
                            Invoices
                        </div>
                        <div role="columnheader" class="pr-4 sm:pr-6 lg:pr-8 3xl:pr-12">
                            <span class="sr-only">Actions</span>
                        </div>
                    </TableHeading>

                    <div
                        v-if="isLoading"
                        class="col-span-full py-16 text-center text-text-secondary">
                        Loading recipients…
                    </div>
                    <div
                        v-else-if="isError"
                        class="col-span-full py-16 text-center text-text-secondary">
                        The recipients could not be loaded. Please reload the page.
                    </div>
                    <div v-else-if="shownRecipients.length === 0" class="col-span-full">
                        <EmptyState
                            :icon="UsersIcon"
                            :title="
                                activeTab === 'active'
                                    ? 'No recipients yet'
                                    : 'No archived recipients'
                            "
                            :description="
                                activeTab === 'active'
                                    ? 'Store each client\'s billing details once and give them their own invoice template.'
                                    : 'Archived recipients can\'t be used for new invoices.'
                            ">
                            <PrimaryButton
                                v-if="activeTab === 'active' && can.createRecipients()"
                                type="button"
                                :icon="PlusIcon"
                                @click="create"
                                >Add your first recipient</PrimaryButton
                            >
                        </EmptyState>
                    </div>

                    <div
                        v-for="recipient in shownRecipients"
                        :key="recipient.id"
                        role="row"
                        data-testid="recipient_row"
                        class="contents group [&>*]:transition [&>*]:border-row-separator [&>*]:bg-row-background [&>*]:border-b">
                        <div role="cell" class="py-3 pr-3 pl-4 sm:pl-6 lg:pl-8 3xl:pl-12 min-w-0">
                            <button
                                type="button"
                                class="font-medium text-text-primary text-left hover:underline focus-visible:outline-none focus-visible:underline disabled:no-underline"
                                :disabled="!can.updateRecipients()"
                                @click="edit(recipient)">
                                {{ recipient.name }}
                            </button>
                            <div
                                v-if="recipient.email"
                                class="text-xs text-text-secondary truncate">
                                {{ recipient.email }}
                            </div>
                        </div>
                        <div
                            role="cell"
                            class="px-3 py-3 flex items-center text-text-secondary min-w-0">
                            <span class="truncate">{{ addressLine(recipient) || '–' }}</span>
                        </div>
                        <div
                            role="cell"
                            class="px-3 py-3 flex items-center text-text-secondary min-w-0">
                            <span class="truncate">{{
                                recipient.client_id
                                    ? (clientNames.get(recipient.client_id) ?? '–')
                                    : '–'
                            }}</span>
                        </div>
                        <div role="cell" class="px-3 py-3 flex items-center">
                            <span
                                v-if="recipientHasTemplate(recipient)"
                                class="inline-flex items-center gap-1 rounded-md border border-input-border px-2 py-0.5 text-xs text-text-secondary">
                                <SparklesIcon
                                    class="size-3.5 text-icon-default"
                                    aria-hidden="true" />
                                Custom
                            </span>
                            <span v-else class="text-xs text-text-tertiary">Defaults</span>
                        </div>
                        <div
                            role="cell"
                            class="px-3 py-3 flex items-center justify-end tabular-nums text-text-secondary">
                            {{ recipient.invoices_count }}
                        </div>
                        <div
                            role="cell"
                            class="flex items-center justify-end pr-4 sm:pr-6 lg:pr-8 3xl:pr-12">
                            <DropdownMenu>
                                <DropdownMenuTrigger as-child>
                                    <RowActionsButton
                                        :label="`Actions for recipient ${recipient.name}`"></RowActionsButton>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent class="min-w-[200px]" align="end">
                                    <DropdownMenuItem
                                        v-if="can.createInvoices() && !recipient.is_archived"
                                        class="flex items-center space-x-3 cursor-pointer"
                                        @click="
                                            router.visit(
                                                `/invoices/create?recipient=${recipient.id}`
                                            )
                                        ">
                                        <DocumentPlusIcon class="w-5 text-icon-active" />
                                        <span>New invoice</span>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        v-if="can.updateRecipients()"
                                        class="flex items-center space-x-3 cursor-pointer"
                                        @click="edit(recipient)">
                                        <PencilSquareIcon class="w-5 text-icon-active" />
                                        <span>Edit</span>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        v-if="can.createRecipients()"
                                        class="flex items-center space-x-3 cursor-pointer"
                                        @click="mutations.duplicateRecipient(recipient)">
                                        <DocumentDuplicateIcon class="w-5 text-icon-active" />
                                        <span>Duplicate</span>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        v-if="can.updateRecipients()"
                                        class="flex items-center space-x-3 cursor-pointer"
                                        @click="toggleArchive(recipient)">
                                        <ArchiveBoxIcon class="w-5 text-icon-active" />
                                        <span>{{
                                            recipient.is_archived ? 'Unarchive' : 'Archive'
                                        }}</span>
                                    </DropdownMenuItem>
                                    <template
                                        v-if="
                                            can.deleteRecipients() && recipient.invoices_count === 0
                                        ">
                                        <DropdownMenuSeparator />
                                        <DropdownMenuItem
                                            class="flex items-center space-x-3 cursor-pointer text-destructive focus:text-destructive"
                                            @click="askDelete(recipient)">
                                            <TrashIcon class="w-5" />
                                            <span>Delete</span>
                                        </DropdownMenuItem>
                                    </template>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <RecipientModal v-model:show="showModal" :recipient="editing"></RecipientModal>
        <ConfirmDialog
            v-model:show="showDelete"
            title="Delete recipient?"
            confirm-label="Delete recipient"
            danger
            @confirm="confirmDelete">
            <strong class="text-text-primary">{{ pendingDelete?.name }}</strong> and its invoice
            template will be deleted. This can't be undone.
        </ConfirmDialog>
    </InvoicingShell>
</template>
