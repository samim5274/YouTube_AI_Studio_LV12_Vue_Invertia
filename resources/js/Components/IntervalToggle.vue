<script setup lang="ts">
import type { Interval } from '@/Types';

const model = defineModel<Interval>({ required: true });
const options: { value: Interval; label: string }[] = [{ value: 'monthly', label: 'Monthly' }, { value: 'annual', label: 'Yearly' }];
</script>

<template>
    <fieldset class="inline-flex rounded-md border border-line p-1">
        <legend class="sr-only">Billing period</legend>
        <label v-for="option in options" :key="option.value" class="cursor-pointer rounded px-3 py-1.5 font-medium has-checked:bg-accent has-checked:text-on-accent has-focus-visible:outline-2">
            <input v-model="model" type="radio" name="interval" class="sr-only" :value="option.value">{{ option.label }}
        </label>
    </fieldset>
</template>
