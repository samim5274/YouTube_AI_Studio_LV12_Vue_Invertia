<script setup lang="ts">
defineProps<{ items: { label: string; value: string; note?: string }[] }>();
</script>

<template>
    <dl class="panel grid grid-cols-2 gap-px overflow-hidden sm:grid-cols-3 lg:grid-cols-[repeat(auto-fit,minmax(9rem,1fr))]">
        <div v-for="item in items" :key="item.label" class="p-4 shadow-[0_0_0_1px_var(--line)]">
            <dt class="text-muted">{{ item.label }}</dt>
            <dd class="mt-1 text-2xl font-semibold tabular-nums">{{ item.value }}</dd>
            <dd v-if="item.note" class="text-muted">{{ item.note }}</dd>
        </div>
    </dl>
</template>
