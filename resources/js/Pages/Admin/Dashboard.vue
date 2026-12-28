<script setup lang="ts">
import { computed } from 'vue';
import SectionPanel from '@/Components/SectionPanel.vue';
import StatList from '@/Components/StatList.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { formatDateTime, formatMoney, formatNumber, formatUsdMicros, label } from '@/Composables/format';
import AdminLayout from '@/Layouts/AdminLayout.vue';

const props = defineProps<{
    stats: Record<string, number>; mrr: Record<string, number>; ai_cost_micros: number; health: Record<string, boolean>; cost_by_provider: { provider: string; cost: number | string; calls: number; failures: number | string }[];
    providers: { id: string; name: string; code: string; health_status: string | null; health_message: string | null; last_checked_at: string | null }[]; failures: { id: string; tenant: string | null; stage: string; at: string | null }[];
}>();
const money = computed(() => [...Object.entries(props.mrr).map(([c, v]) => ({ label: `Monthly revenue, ${c}`, value: formatMoney(v, c) })), { label: 'AI cost this month', value: formatUsdMicros(props.ai_cost_micros), note: 'Platform keys only' }]);
const counts = computed(() => Object.entries(props.stats).map(([k, v]) => ({ label: label(k), value: formatNumber(v) })));
</script>

<template>
    <AdminLayout title="Platform dashboard" text="Totals only. Customer content is not shown here.">
        <StatList :items="money" /><StatList :items="counts" />
        <div class="grid items-start gap-6 lg:grid-cols-2">
            <SectionPanel title="System health"><ul class="space-y-2"><li v-for="(ok, name) in health" :key="name" class="flex justify-between"><span>{{ label(String(name)) }}</span><StatusBadge :status="ok ? 'healthy' : 'down'" /></li></ul><p class="mt-3"><a href="/horizon" class="link">Open Horizon</a> for queue details.</p></SectionPanel>
            <SectionPanel title="AI providers"><ul class="space-y-2"><li v-for="p in providers" :key="p.id"><div class="flex justify-between"><span>{{ p.name }}</span><StatusBadge :status="p.health_status ?? 'unknown'" /></div><p class="text-muted">{{ p.health_message }} {{ p.last_checked_at ? formatDateTime(p.last_checked_at) : 'Not checked yet' }}</p></li></ul></SectionPanel>
        </div>
        <SectionPanel title="AI cost by provider this month" flush><table class="data-table"><thead><tr><th>Provider</th><th class="num">Calls</th><th class="num">Failures</th><th class="num">Cost</th></tr></thead><tbody><tr v-for="c in cost_by_provider" :key="c.provider"><td>{{ c.provider }}</td><td class="num">{{ formatNumber(c.calls) }}</td><td class="num">{{ formatNumber(Number(c.failures)) }}</td><td class="num">{{ formatUsdMicros(Number(c.cost)) }}</td></tr><tr v-if="!cost_by_provider.length"><td colspan="4" class="text-muted">No calls yet.</td></tr></tbody></table></SectionPanel>
        <SectionPanel title="Latest failed jobs" flush><table class="data-table"><thead><tr><th>Workspace</th><th>Step</th><th>Time</th></tr></thead><tbody><tr v-for="f in failures" :key="f.id"><td>{{ f.tenant }}</td><td>{{ label(f.stage) }}</td><td>{{ formatDateTime(f.at) }}</td></tr><tr v-if="!failures.length"><td colspan="3" class="text-muted">None.</td></tr></tbody></table></SectionPanel>
    </AdminLayout>
</template>
