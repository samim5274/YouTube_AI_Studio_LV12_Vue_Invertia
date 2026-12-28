<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import EmptyState from '@/Components/EmptyState.vue';
import ProjectTable from '@/Components/ProjectTable.vue';
import SectionPanel from '@/Components/SectionPanel.vue';
import StatList from '@/Components/StatList.vue';
import { formatNumber, label } from '@/Composables/format';
import { useWorkspace } from '@/Composables/useWorkspace';
import AppLayout from '@/Layouts/AppLayout.vue';
import type { ProjectRow, Usage } from '@/Types';

const props = defineProps<{
    stats: { channels: number; videos: number; published: number; scheduled: number; processing: number; attention: number };
    plan: { monthly_credits: number; daily_video_limit: number; used_today: number }; usage: Usage;
    automation: { enabled: boolean; paused_reason: string | null; daily_video_target: number }; recent: ProjectRow[];
    setup: { channel: boolean; ai: boolean; voice: boolean; automation: boolean };
}>();
const { workspace, can } = useWorkspace();
const steps = computed(() => [
    { done: props.setup.channel, text: 'Connect a YouTube channel', href: '/channels', needs: 'channels.manage' as const },
    { done: props.setup.ai, text: 'Set up an AI provider', href: '/settings/providers', needs: 'credentials.manage' as const },
    { done: props.setup.voice, text: 'Add a narration voice', href: '/settings/providers', needs: 'credentials.manage' as const },
    { done: props.setup.automation, text: 'Turn on daily automation', href: '/automation', needs: 'automation.manage' as const },
]);
const items = computed(() => [
    { label: 'Credits left', value: formatNumber(workspace.value?.credits ?? 0), note: `${formatNumber(props.plan.monthly_credits)} a month` },
    { label: 'Made today', value: `${props.plan.used_today} / ${props.plan.daily_video_limit}` },
    { label: 'In production', value: formatNumber(props.stats.processing) }, { label: 'Scheduled', value: formatNumber(props.stats.scheduled) },
    { label: 'Published', value: formatNumber(props.stats.published) }, { label: 'Need attention', value: formatNumber(props.stats.attention) },
]);
</script>

<template>
    <AppLayout title="Overview">
        <template v-if="can('content.edit')" #actions><AppButton href="/projects?new=1">Make a video</AppButton></template>
        <SectionPanel v-if="steps.some((s) => !s.done)" title="Finish setting up">
            <ol class="grid gap-3 sm:grid-cols-2">
                <li v-for="step in steps" :key="step.text" class="flex gap-3">
                    <span aria-hidden="true" :class="step.done ? 'text-ok' : 'text-muted'">{{ step.done ? '✓' : '○' }}</span>
                    <span v-if="step.done" class="text-muted">{{ step.text }}<span class="sr-only"> (done)</span></span>
                    <Link v-else-if="can(step.needs)" :href="step.href" class="link">{{ step.text }}</Link><span v-else>{{ step.text }}</span>
                </li>
            </ol>
        </SectionPanel>
        <StatList :items="items" />
        <p class="text-muted">
            Automation is <strong class="text-ink">{{ automation.enabled && !automation.paused_reason ? `on, ${automation.daily_video_target} videos a day` : 'off' }}</strong><template v-if="automation.paused_reason"> ({{ label(automation.paused_reason).toLowerCase() }})</template>.
            <Link v-if="can('automation.manage')" href="/automation" class="link">Change</Link>
        </p>
        <SectionPanel title="Latest videos" flush>
            <ProjectTable v-if="recent.length" :projects="recent" />
            <EmptyState v-else title="No videos yet" text="Your videos appear here as soon as production starts." />
        </SectionPanel>
    </AppLayout>
</template>
