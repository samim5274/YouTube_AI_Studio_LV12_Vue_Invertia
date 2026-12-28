<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppButton from './AppButton.vue';
import ModalDialog from './ModalDialog.vue';

const props = withDefaults(defineProps<{ url: string; method?: 'post' | 'delete' | 'patch'; data?: Record<string, string | number | boolean>; label: string; title: string; text: string; variant?: 'danger' | 'secondary' }>(), {
    method: 'post', data: undefined, variant: 'danger',
});
const open = ref(false);
const busy = ref(false);
const confirm = (): void =>
    router.visit(props.url, { method: props.method, data: props.data ?? {}, preserveScroll: true, onStart: () => (busy.value = true), onFinish: () => { busy.value = false; open.value = false; } });
</script>

<template>
    <AppButton :variant="variant" @click="open = true">{{ label }}</AppButton>
    <ModalDialog v-model="open" :title="title">
        <p>{{ text }}</p>
        <div class="mt-6 flex justify-end gap-3">
            <AppButton variant="secondary" @click="open = false">Go back</AppButton>
            <AppButton variant="danger" :busy="busy" @click="confirm">{{ label }}</AppButton>
        </div>
    </ModalDialog>
</template>
