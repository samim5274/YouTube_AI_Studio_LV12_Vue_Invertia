<script setup lang="ts">
import { computed } from 'vue';
import { label } from '@/Composables/format';

const props = defineProps<{ status: string }>();
const tone = computed(() => {
    if (['published', 'active', 'paid', 'connected', 'passed', 'completed', 'ready', 'healthy', 'approved', 'succeeded', 'ok'].includes(props.status)) return { color: 'text-ok', mark: '✓' };
    if (['failed', 'expired', 'suspended', 'quarantined', 'mismatch', 'down', 'error', 'revoked', 'rejected', 'missing', 'unhealthy'].includes(props.status)) return { color: 'text-bad', mark: '✕' };
    if (['past_due', 'needs_reconciliation', 'pending_review', 'needs_refund', 'reauth_required', 'private_locked', 'degraded', 'warning', 'open', 'skipped'].includes(props.status)) return { color: 'text-warn', mark: '!' };
    return { color: 'text-muted', mark: '•' };
});
</script>

<template>
    <span class="inline-flex items-center gap-1.5 font-medium whitespace-nowrap" :class="tone.color"><span aria-hidden="true">{{ tone.mark }}</span>{{ label(status) }}</span>
</template>
