<script setup lang="ts">
defineProps<{ label: string; hint?: string; error?: string }>();
const model = defineModel<boolean>();
</script>

<template>
    <div>
        <label class="flex items-start gap-3">
            <input v-model="model" type="checkbox" class="mt-1 size-4 shrink-0 accent-accent">
            <span><span class="font-medium">{{ label }}</span><span v-if="hint" class="block text-muted">{{ hint }}</span></span>
        </label>
        <p v-if="error" class="mt-1 text-bad" role="alert">{{ error }}</p>
    </div>
</template>
