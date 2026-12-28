<script setup lang="ts">
import { computed } from 'vue';
import { label } from '@/Composables/format';
import type { StageName, StageState } from '@/Types';

/** The ten production steps as one strip, so a list of videos can be read at a glance. */
const props = defineProps<{ stages: StageState[]; detailed?: boolean }>();
const ORDER: StageName[] = ['research', 'script', 'voice', 'visuals', 'render', 'thumbnail', 'metadata', 'quality', 'publish', 'confirm'];
const steps = computed(() => ORDER.map((name) => props.stages.find((s) => s.stage === name) ?? { stage: name, status: 'waiting', progress: 0, attempts: 0, error: null }));
const done = computed(() => steps.value.filter((s) => s.status === 'completed').length);
const fill = (status: string): string => ({ completed: 'bg-ok', running: 'bg-accent animate-pulse', queued: 'bg-accent/40', failed: 'bg-bad' })[status] ?? 'bg-sunken';
</script>

<template>
    <ol v-if="detailed" class="grid grid-cols-2 gap-3 sm:grid-cols-5">
        <li v-for="step in steps" :key="step.stage">
            <span class="mb-2 block h-1.5 rounded-full" :class="fill(step.status)" />
            <span class="block font-medium">{{ label(step.stage) }}</span>
            <span class="text-muted">{{ step.status === 'running' && step.progress > 0 ? `${step.progress}%` : label(step.status) }}</span>
        </li>
    </ol>
    <div v-else class="flex w-32 gap-0.5" role="img" :aria-label="`${done} of ${steps.length} steps done`">
        <span v-for="step in steps" :key="step.stage" class="h-1.5 flex-1 rounded-full" :class="fill(step.status)" :title="`${label(step.stage)}: ${label(step.status)}`" />
    </div>
</template>
