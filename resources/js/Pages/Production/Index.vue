<script setup lang="ts">
import { router, usePoll } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import EmptyState from '@/Components/EmptyState.vue';
import ModalDialog from '@/Components/ModalDialog.vue';
import PaginationNav from '@/Components/PaginationNav.vue';
import ProjectTable from '@/Components/ProjectTable.vue';
import SectionPanel from '@/Components/SectionPanel.vue';
import VideoForm from '@/Components/VideoForm.vue';
import { label } from '@/Composables/format';
import { useWorkspace } from '@/Composables/useWorkspace';
import AppLayout from '@/Layouts/AppLayout.vue';
import type { Option, Paginated, ProjectRow, TitledOption } from '@/Types';

const props = defineProps<{ projects: Paginated<ProjectRow>; filters: { status?: string | null }; statuses: string[]; channels: TitledOption[]; niches: Option[] }>();
const { can } = useWorkspace();
const creating = ref(false);
if (typeof window !== 'undefined' && new URLSearchParams(window.location.search).has('new') && props.channels.length) setTimeout(() => (creating.value = true));
usePoll(8000, { only: ['projects'] });
const filter = (event: Event): void => { const status = (event.target as HTMLSelectElement).value; router.get('/projects', status ? { status } : {}, { preserveState: true }); };
</script>

<template>
    <AppLayout title="Production" text="Every video and the step it has reached. This page updates by itself.">
        <template #actions>
            <select class="control w-44" aria-label="Filter by status" :value="filters.status ?? ''" @change="filter"><option value="">All statuses</option><option v-for="s in statuses" :key="s" :value="s">{{ label(s) }}</option></select>
            <AppButton v-if="can('content.edit') && channels.length" @click="creating = true">Make a video</AppButton>
        </template>
        <SectionPanel title="Videos" flush>
            <ProjectTable v-if="projects.data.length" :projects="projects.data" />
            <EmptyState v-else title="No videos here" :text="channels.length ? undefined : 'Connect a channel first.'"><AppButton v-if="!channels.length" href="/channels">Go to channels</AppButton></EmptyState>
            <PaginationNav :page="projects" />
        </SectionPanel>
        <ModalDialog v-model="creating" title="Make a video"><VideoForm :channels="channels" :niches="niches" /></ModalDialog>
    </AppLayout>
</template>
