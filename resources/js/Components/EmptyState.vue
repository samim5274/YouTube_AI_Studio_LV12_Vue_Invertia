<script setup lang="ts">
defineProps<{ title: string; text?: string }>();
</script>

<template>
    <div class="px-6 py-12 text-center">
        <p class="text-base font-semibold">{{ title }}</p>
        <p v-if="text" class="mx-auto mt-1 max-w-md text-muted">{{ text }}</p>
        <div v-if="$slots.default" class="mt-4 flex justify-center"><slot /></div>
    </div>
</template>
