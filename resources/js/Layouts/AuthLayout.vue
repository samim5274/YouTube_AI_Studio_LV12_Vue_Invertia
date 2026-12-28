<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

defineProps<{ title: string; text?: string; status?: string | null; wide?: boolean }>();
</script>

<template>
    <Head :title="title" />
    <main class="mx-auto flex min-h-dvh flex-col justify-center px-4 py-10" :class="wide ? 'max-w-6xl' : 'max-w-md'">
        <p class="mb-6 font-semibold text-accent">AI YouTube Studio</p>
        <h1 class="text-2xl">{{ title }}</h1>
        <p v-if="text" class="mt-1 max-w-prose text-muted">{{ text }}</p>
        <p v-if="status" class="panel mt-4 border-ok px-4 py-3" role="status">{{ status }}</p>
        <div class="mt-6"><slot /></div>
    </main>
</template>
