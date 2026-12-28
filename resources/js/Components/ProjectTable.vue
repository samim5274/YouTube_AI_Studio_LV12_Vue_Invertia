<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import StageStrip from './StageStrip.vue';
import StatusBadge from './StatusBadge.vue';
import { formatDateTime, label } from '@/Composables/format';
import type { ProjectRow } from '@/Types';

withDefaults(defineProps<{ projects: ProjectRow[]; linked?: boolean }>(), { linked: true });
</script>

<template>
    <table class="data-table">
        <thead><tr><th>Video</th><th>Channel</th><th>Status</th><th>Progress</th><th>Created</th></tr></thead>
        <tbody>
            <tr v-for="p in projects" :key="p.id">
                <td class="min-w-56"><Link v-if="linked" :href="`/projects/${p.id}`" class="link">{{ p.title }}</Link><span v-else>{{ p.title }}</span><span class="block text-muted">{{ label(p.format) }}</span></td>
                <td>{{ p.channel ?? '–' }}</td>
                <td><StatusBadge :status="p.status" /><span v-if="p.failure" class="block max-w-xs text-muted">{{ p.failure }}</span></td>
                <td><StageStrip v-if="p.stages.length" :stages="p.stages" /><span v-else class="text-muted">{{ label(p.stage) }}</span></td>
                <td class="whitespace-nowrap">{{ formatDateTime(p.created_at) }}</td>
            </tr>
        </tbody>
    </table>
</template>
