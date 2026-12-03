<script setup lang="ts">
import MainContainer from '@/packages/ui/src/MainContainer.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageTitle from '@/Components/Common/PageTitle.vue';
import { FileText } from '@lucide/vue';
</script>

<template>
    <AppLayout title="Invoices" data-testid="invoices_view">
        <MainContainer
            class="py-5 border-b border-default-background-separator flex justify-between items-center">
            <PageTitle :icon="FileText" title="Invoices"></PageTitle>
        </MainContainer>
        <MainContainer class="py-10">
            <p class="text-text-secondary">
                Invoicing UI coming soon. The invoicing API is already available under
                <code>/api/v1/organizations/{organization}/invoices</code>.
            </p>
        </MainContainer>
    </AppLayout>
</template>
