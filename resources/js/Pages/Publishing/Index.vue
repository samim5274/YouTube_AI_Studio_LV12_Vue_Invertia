<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import EmptyState from '@/Components/EmptyState.vue';
import PaginationNav from '@/Components/PaginationNav.vue';
import SectionPanel from '@/Components/SectionPanel.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { formatDateTime, label } from '@/Composables/format';
import AppLayout from '@/Layouts/AppLayout.vue';
import type { Paginated, Publication } from '@/Types';

defineProps<{ publications: Paginated<Publication & { title: string | null; format: string | null; channel: string | null }> }>();
</script>

<template>
    <AppLayout title="Publishing" text="What was sent to YouTube, and whether YouTube confirmed it.">
        <SectionPanel title="Uploads" flush>
            <table v-if="publications.data.length" class="data-table">
                <thead><tr><th>Video</th><th>Channel</th><th>Status</th><th>Time</th><th>YouTube</th></tr></thead>
                <tbody><tr v-for="p in publications.data" :key="p.id"><td class="min-w-56"><Link :href="`/projects/${p.project_id}`" class="link">{{ p.title ?? 'Deleted video' }}</Link><span class="block text-muted">{{ label(p.format) }}</span></td><td>{{ p.channel }}</td><td><StatusBadge :status="p.status" /><span v-if="p.error" class="block max-w-xs text-muted">{{ p.error }}</span></td><td class="whitespace-nowrap">{{ formatDateTime(p.published_at ?? p.publish_at) }}</td><td><a v-if="p.youtube_url" :href="p.youtube_url" target="_blank" rel="noopener" class="link">Open</a><span v-else>–</span></td></tr></tbody>
            </table>
            <EmptyState v-else title="Nothing published yet" text="Videos appear here when their upload starts." /><PaginationNav :page="publications" />
        </SectionPanel>
    </AppLayout>
</template>
