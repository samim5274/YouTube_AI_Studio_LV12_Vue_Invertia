<script setup lang="ts">
import FormField from './FormField.vue';

withDefaults(defineProps<{ label: string; error?: string; hint?: string; type?: string; autocomplete?: string; required?: boolean; rows?: number; maxlength?: number; min?: number; max?: number; placeholder?: string }>(), {
    type: 'text', error: undefined, hint: undefined, autocomplete: undefined, rows: undefined, maxlength: undefined, min: undefined, max: undefined, placeholder: undefined,
});
const model = defineModel<string | number | null>();
</script>

<template>
    <FormField v-slot="{ id, invalid, describedBy }" :label="label" :error="error" :hint="hint">
        <textarea v-if="rows" :id="id" v-model="model" class="control" :rows="rows" :required="required" :maxlength="maxlength" :placeholder="placeholder" :aria-invalid="invalid" :aria-describedby="describedBy" />
        <input v-else :id="id" v-model="model" class="control" :type="type" :autocomplete="autocomplete" :required="required" :maxlength="maxlength" :min="min" :max="max" :placeholder="placeholder" :aria-invalid="invalid" :aria-describedby="describedBy">
    </FormField>
</template>
