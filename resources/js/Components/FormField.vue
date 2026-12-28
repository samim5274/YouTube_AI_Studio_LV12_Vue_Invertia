<script setup lang="ts">
import { useId } from 'vue';

defineProps<{ label: string; error?: string; hint?: string }>();
const id = useId();
</script>

<template>
    <div>
        <label :for="id" class="mb-1 block font-medium">{{ label }}</label>
        <slot :id="id" :invalid="Boolean(error)" :described-by="error || hint ? `${id}-note` : undefined" />
        <p v-if="error" :id="`${id}-note`" class="mt-1 text-bad" role="alert">{{ error }}</p>
        <p v-else-if="hint" :id="`${id}-note`" class="mt-1 text-muted">{{ hint }}</p>
    </div>
</template>
