<script setup lang="ts" generic="T extends string | number | null">
import FormField from './FormField.vue';

defineProps<{ label: string; options: { value: T; label: string }[]; error?: string; hint?: string; required?: boolean }>();
const model = defineModel<T>();
</script>

<template>
    <FormField v-slot="{ id, invalid, describedBy }" :label="label" :error="error" :hint="hint">
        <select :id="id" v-model="model" class="control" :required="required" :aria-invalid="invalid" :aria-describedby="describedBy">
            <option v-for="option in options" :key="String(option.value)" :value="option.value">{{ option.label }}</option>
        </select>
    </FormField>
</template>
