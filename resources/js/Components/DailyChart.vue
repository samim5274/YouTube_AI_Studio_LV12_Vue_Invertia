<script setup lang="ts">
import { computed, ref } from 'vue';
import { formatDate, formatNumber } from '@/Composables/format';

const props = defineProps<{ title: string; points: { date: string; value: number }[] }>();
const HEIGHT = 180;
const active = ref<number | null>(null);
const max = computed(() => {
    const top = Math.max(1, ...props.points.map((p) => p.value));
    const step = Math.max(1, 10 ** Math.floor(Math.log10(top)) / 5);
    return Math.ceil(top / step) * step;
});
const current = computed(() => (active.value === null ? null : props.points[active.value]));
const move = (step: number): void => {
    const next = active.value === null ? props.points.length - 1 : active.value + step;
    active.value = Math.min(props.points.length - 1, Math.max(0, next));
};
</script>

<template>
    <figure>
        <figcaption class="mb-3 flex flex-wrap justify-between gap-2">
            <span class="font-medium">{{ title }}</span>
            <span class="text-muted tabular-nums" aria-live="polite">{{ current ? `${formatDate(current.date)}: ${formatNumber(current.value)}` : 'Point at a day for its value' }}</span>
        </figcaption>
        <div class="flex gap-2">
            <div class="flex flex-col justify-between text-right text-xs text-muted tabular-nums" :style="{ height: `${HEIGHT}px` }" aria-hidden="true"><span>{{ formatNumber(max) }}</span><span>0</span></div>
            <div
                class="flex min-w-0 flex-1 items-end border-y border-line" :style="{ height: `${HEIGHT}px` }" tabindex="0" role="img" :aria-label="`${title}, bar chart. The same numbers are in the table below.`"
                @mouseleave="active = null" @blur="active = null" @keydown.left.prevent="move(-1)" @keydown.right.prevent="move(1)"
            >
                <div v-for="(point, i) in points" :key="point.date" class="flex h-full flex-1 items-end px-px" @mouseenter="active = i" @click="active = i">
                    <div class="mx-auto w-full max-w-6 rounded-t bg-accent" :class="active !== null && active !== i ? 'opacity-45' : ''" :style="{ height: `${(point.value / max) * 100}%` }" />
                </div>
            </div>
        </div>
        <details class="mt-3">
            <summary class="cursor-pointer text-muted">Show as table</summary>
            <div class="mt-2 max-h-64 overflow-auto"><table class="data-table">
                <thead><tr><th>Date</th><th class="num">{{ title }}</th></tr></thead>
                <tbody><tr v-for="point in points" :key="point.date"><td>{{ formatDate(point.date) }}</td><td class="num">{{ formatNumber(point.value) }}</td></tr></tbody>
            </table></div>
        </details>
    </figure>
</template>
