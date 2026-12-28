<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = withDefaults(defineProps<{ variant?: 'primary' | 'secondary' | 'danger'; type?: 'button' | 'submit'; href?: string; busy?: boolean; disabled?: boolean }>(), {
    variant: 'primary', type: 'button', href: undefined,
});
const styles = computed(() => [
    'inline-flex min-h-10 items-center justify-center gap-2 rounded-md border px-4 py-2 font-medium whitespace-nowrap transition-opacity hover:opacity-85 disabled:cursor-not-allowed disabled:opacity-50',
    { primary: 'border-accent bg-accent text-on-accent', secondary: 'border-line bg-surface text-ink', danger: 'border-bad bg-surface text-bad' }[props.variant],
]);
</script>

<template>
    <Link v-if="href" :href="href" :class="styles"><slot /></Link>
    <button v-else :type="type" :class="styles" :disabled="disabled || busy" :aria-busy="busy"><slot /></button>
</template>
