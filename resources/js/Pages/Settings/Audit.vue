<script setup lang="ts">
import AuditTable, { type AuditRow } from '@/Components/AuditTable.vue';
import PaginationNav from '@/Components/PaginationNav.vue';
import SectionPanel from '@/Components/SectionPanel.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import type { Paginated } from '@/Types';

defineProps<{ logs: Paginated<AuditRow> }>();
</script>

<template>
    <AppLayout title="Activity log" text="Who changed what in this workspace, including API tokens and support staff."><SectionPanel title="Activity" flush><AuditTable :rows="logs.data" /><PaginationNav :page="logs" /></SectionPanel></AppLayout>
</template>
