<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppButton from './AppButton.vue';

const props = defineProps<{ url: string; value: string; label: string }>();
const search = ref(props.value);
</script>

<template>
    <form class="flex gap-3" role="search" @submit.prevent="router.get(url, search ? { search } : {}, { preserveState: true })"><input v-model="search" type="search" class="control max-w-xs" :aria-label="label" :placeholder="label"><AppButton type="submit" variant="secondary">Search</AppButton></form>
</template>
