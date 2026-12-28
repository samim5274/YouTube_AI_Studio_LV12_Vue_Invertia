<script setup lang="ts">
import AuditTable, { type AuditRow } from '@/Components/AuditTable.vue';
import PaginationNav from '@/Components/PaginationNav.vue';
import SectionPanel from '@/Components/SectionPanel.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import type { Paginated } from '@/Types';

defineProps<{ logs: Paginated<AuditRow> }>();
</script>

<template>
    <AdminLayout title="Audit log"><SectionPanel title="All workspaces" flush><AuditTable :rows="logs.data" show-tenant /><PaginationNav :page="logs" /></SectionPanel></AdminLayout>
</template>
