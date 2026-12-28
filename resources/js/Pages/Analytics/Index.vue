<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import DailyChart from '@/Components/DailyChart.vue';
import EmptyState from '@/Components/EmptyState.vue';
import SectionPanel from '@/Components/SectionPanel.vue';
import StatList from '@/Components/StatList.vue';
import { formatNumber } from '@/Composables/format';
import { useWorkspace } from '@/Composables/useWorkspace';
import AppLayout from '@/Layouts/AppLayout.vue';
import type { TitledOption } from '@/Types';

const props = defineProps<{
    allowed: boolean; days: number; channelId: string | null; channels: TitledOption[]; videos: { id: string; title: string | null; views: number; minutes_watched: number }[];
    summary: { views: number; minutes_watched: number; subscribers_net: number; daily: { date: string; views: number; minutes_watched: number }[] } | null;
}>();
const { can } = useWorkspace();
const load = (days: number, channel: string | null): void => router.get('/analytics', { days, ...(channel ? { channel } : {}) }, { preserveState: true });
const stats = computed(() => props.summary ? [
    { label: 'Views', value: formatNumber(props.summary.views) }, { label: 'Hours watched', value: formatNumber(Math.round(props.summary.minutes_watched / 60)) }, { label: 'Net subscribers', value: formatNumber(props.summary.subscribers_net) },
] : []);
</script>

<template>
    <AppLayout title="Analytics" text="From YouTube, usually two to three days behind.">
        <div v-if="!allowed" class="panel"><EmptyState title="Analytics is not in your plan" text="Upgrade to see views, watch time and subscribers for every channel."><AppButton v-if="can('billing.manage')" href="/billing">See plans</AppButton></EmptyState></div>
        <template v-else>
            <div class="flex flex-wrap gap-3">
                <select class="control w-40" aria-label="Period" :value="days" @change="load(Number(($event.target as HTMLSelectElement).value), channelId)"><option :value="7">Last 7 days</option><option :value="28">Last 28 days</option><option :value="90">Last 90 days</option></select>
                <select class="control w-56" aria-label="Channel" :value="channelId ?? ''" @change="load(days, ($event.target as HTMLSelectElement).value || null)"><option value="">All channels</option><option v-for="c in channels" :key="c.id" :value="c.id">{{ c.title }}</option></select>
            </div>
            <StatList :items="stats" />
            <SectionPanel title="Daily views"><DailyChart v-if="summary?.daily.length" title="Views" :points="summary.daily.map((d) => ({ date: d.date, value: d.views }))" /><EmptyState v-else title="No data for this period" text="Numbers are collected once a day after a channel is connected." /></SectionPanel>
            <SectionPanel v-if="videos.length" title="Top videos" text="Across all channels in this workspace." flush>
                <table class="data-table"><thead><tr><th>Video</th><th class="num">Views</th><th class="num">Minutes watched</th></tr></thead><tbody><tr v-for="v in videos" :key="v.id"><td>{{ v.title ?? 'Deleted video' }}</td><td class="num">{{ formatNumber(v.views) }}</td><td class="num">{{ formatNumber(v.minutes_watched) }}</td></tr></tbody></table>
            </SectionPanel>
        </template>
    </AppLayout>
</template>
