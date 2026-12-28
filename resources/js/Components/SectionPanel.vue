<script setup lang="ts">
defineProps<{ title: string; text?: string; flush?: boolean }>();
</script>

<template>
    <section class="panel min-w-0">
        <header class="flex flex-wrap items-start justify-between gap-3 px-5 pt-5" :class="flush ? 'pb-3' : ''">
            <div><h2 class="text-base">{{ title }}</h2><p v-if="text" class="max-w-prose text-muted">{{ text }}</p></div>
            <slot name="actions" />
        </header>
        <div :class="flush ? 'relative overflow-x-auto' : 'p-5'"><slot /></div>
    </section>
</template>
