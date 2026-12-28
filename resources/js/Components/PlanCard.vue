<script setup lang="ts">
import { computed } from 'vue';
import { count, formatMoney, formatNumber } from '@/Composables/format';
import type { Interval, Plan } from '@/Types';

const props = defineProps<{ plan: Plan; interval: Interval }>();
const price = computed(() => (props.interval === 'annual' ? props.plan.annual_price_minor : props.plan.monthly_price_minor));
const limits = computed(() => [
    `${formatNumber(props.plan.monthly_credits)} credits a month`,
    `${count(props.plan.daily_video_limit, 'video')} a day, up to ${Math.floor(props.plan.max_video_duration_seconds / 60)} min each`,
    `${count(props.plan.max_channels, 'channel')}, ${count(props.plan.max_members, 'team member')}`,
    `${formatNumber(Math.round(props.plan.storage_limit_mb / 1024))} GB storage`,
    props.plan.analytics_access ? 'Analytics included' : 'No analytics',
    props.plan.mcp_access ? 'API and MCP access' : 'No API or MCP access',
]);
</script>

<template>
    <article class="panel flex flex-col p-5">
        <h3 class="text-lg">{{ plan.name }}</h3>
        <p class="mt-1"><span class="text-2xl font-semibold tabular-nums">{{ price === 0 ? 'Free' : formatMoney(price, plan.currency) }}</span><span v-if="price > 0" class="text-muted"> / {{ interval === 'annual' ? 'year' : 'month' }}</span></p>
        <p v-if="plan.description" class="mt-1 text-muted">{{ plan.description }}</p>
        <ul class="my-4 space-y-1"><li v-for="limit in limits" :key="limit">{{ limit }}</li></ul>
        <div class="mt-auto"><slot /></div>
    </article>
</template>
