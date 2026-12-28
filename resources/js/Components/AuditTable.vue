<script setup lang="ts">
import { formatDateTime, label } from '@/Composables/format';

export interface AuditRow { id: number; action: string; user: string | null; actor: string; ip: string | null; at: string; tenant_id?: string | null }
defineProps<{ rows: AuditRow[]; showTenant?: boolean }>();
</script>

<template>
    <table class="data-table">
        <thead><tr><th>Time</th><th>Action</th><th>By</th><th v-if="showTenant">Workspace ID</th><th>IP address</th></tr></thead>
        <tbody><tr v-for="r in rows" :key="r.id"><td class="whitespace-nowrap">{{ formatDateTime(r.at) }}</td><td>{{ label(r.action) }}</td><td>{{ r.user ?? label(r.actor) }}<span v-if="r.user && r.actor !== 'user'" class="text-muted"> via {{ r.actor }}</span></td><td v-if="showTenant" class="font-mono text-xs">{{ r.tenant_id ?? '–' }}</td><td>{{ r.ip ?? '–' }}</td></tr></tbody>
    </table>
</template>
