<script setup lang="ts">
import { useId, useTemplateRef, watch } from 'vue';

const open = defineModel<boolean>({ required: true });
defineProps<{ title: string }>();
const id = useId();
const dialog = useTemplateRef<HTMLDialogElement>('dialog');
// The native dialog element supplies focus trapping, Escape and the inert background.
watch(open, (value) => (value ? dialog.value?.showModal() : dialog.value?.close()), { flush: 'post' });
</script>

<template>
    <dialog ref="dialog" class="panel m-auto max-h-[90dvh] w-[min(36rem,calc(100vw-2rem))] overflow-y-auto p-6 text-ink" :aria-labelledby="id" @close="open = false">
        <div class="mb-4 flex items-start justify-between gap-4">
            <h2 :id="id" class="text-lg">{{ title }}</h2>
            <button type="button" class="-m-2 p-2 text-muted" aria-label="Close" @click="open = false">✕</button>
        </div>
        <slot v-if="open" />
    </dialog>
</template>
