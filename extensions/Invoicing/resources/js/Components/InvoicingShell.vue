<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { FileText } from '@lucide/vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import MainContainer from '@/packages/ui/src/MainContainer.vue';
import PageTitle from '@/Components/Common/PageTitle.vue';
import { invoicingPermissions } from '../lib/permissions';

const props = defineProps<{
    title: string;
}>();

const page = usePage();

const tabs = computed(() =>
    [
        { href: '/invoices', label: 'Invoices', visible: true },
        {
            href: '/invoices/recipients',
            label: 'Recipients',
            visible: invoicingPermissions.viewRecipients(),
        },
        {
            href: '/invoices/settings',
            label: 'Settings',
            visible: invoicingPermissions.viewSettings(),
        },
    ].filter((tab) => tab.visible)
);

function isActive(href: string): boolean {
    const path = page.url.split('?')[0] ?? '';
    if (href === '/invoices') {
        return path === '/invoices' || /^\/invoices\/(create|[0-9a-f-]{36})$/.test(path);
    }
    return path.startsWith(href);
}
</script>

<template>
    <AppLayout :title="props.title" data-testid="invoices_view">
        <MainContainer
            class="py-3 sm:py-5 border-b border-default-background-separator flex flex-wrap gap-3 justify-between items-center">
            <div class="flex items-center space-x-3 sm:space-x-6 min-w-0">
                <PageTitle :icon="FileText" title="Invoices"></PageTitle>
                <nav aria-label="Invoicing" class="flex items-center space-x-0.5 sm:space-x-1">
                    <Link
                        v-for="tab in tabs"
                        :key="tab.href"
                        :href="tab.href"
                        :aria-current="isActive(tab.href) ? 'page' : undefined"
                        :data-state="isActive(tab.href) ? 'active' : 'inactive'"
                        class="rounded-md px-2 sm:px-3 border py-1.5 text-xs sm:text-sm font-medium text-text-tertiary hover:text-text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring data-[state=active]:bg-tab-background data-[state=active]:border-input-border data-[state=active]:text-text-primary border-tab-border">
                        {{ tab.label }}
                    </Link>
                </nav>
            </div>
            <div class="flex items-center gap-2">
                <slot name="actions"></slot>
            </div>
        </MainContainer>
        <slot></slot>
    </AppLayout>
</template>

<style>
/* Note: The core text input has no disabled style; locked invoice fields must look read only */
.invoicing-form input:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}
</style>
