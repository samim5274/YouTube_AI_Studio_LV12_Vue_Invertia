<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import AppButton from './AppButton.vue';
import CheckField from './CheckField.vue';
import SectionPanel from './SectionPanel.vue';
import { label } from '@/Composables/format';

export interface AdminProvider {
    id: string; code: string; name: string; is_active: boolean; health_status: string | null; health_message: string | null; configured: boolean; commercial_use: boolean;
    models: { id: string; code: string; capability: string; input_price_micros: number; output_price_micros: number; price_unit: string; is_active: boolean; is_default: boolean }[];
}
const props = defineProps<{ provider: AdminProvider }>();
const form = useForm({ is_active: props.provider.is_active, commercial_use: props.provider.commercial_use, models: props.provider.models.map((m) => ({ ...m })) });
</script>

<template>
    <SectionPanel :title="provider.name" :text="provider.configured ? 'Platform key is set.' : 'No platform key. Set it in the server environment; it cannot be entered here.'">
        <form class="space-y-4" @submit.prevent="form.put(`/admin/providers/${provider.id}`, { preserveScroll: true })">
            <CheckField v-model="form.is_active" label="Available to customers" /><CheckField v-model="form.commercial_use" label="Our account allows commercial use by our customers" hint="Confirm this from your contract. Until then, videos made with the platform key are held before publishing." />
            <div class="overflow-x-auto"><table class="data-table"><thead><tr><th>Model</th><th>Use</th><th>Input price</th><th>Output price</th><th>On</th></tr></thead><tbody><tr v-for="m in form.models" :key="m.id"><td><input v-model="m.code" class="control min-w-48" required :aria-label="`Code of ${m.code}`"></td><td>{{ label(m.capability) }}<span class="block text-muted">per {{ m.price_unit === 'second' ? 'second' : `million ${m.price_unit}s` }}</span></td><td><input v-model.number="m.input_price_micros" type="number" min="0" class="control w-32" required :aria-label="`Input price of ${m.code}`"></td><td><input v-model.number="m.output_price_micros" type="number" min="0" class="control w-32" required :aria-label="`Output price of ${m.code}`"></td><td><input v-model="m.is_active" type="checkbox" class="size-4 accent-accent" :aria-label="`${m.code} on`"></td></tr></tbody></table></div>
            <p class="text-muted">Prices are in millionths of a US dollar and are used for cost reports.</p><AppButton type="submit" :busy="form.processing">Save {{ provider.name }}</AppButton>
        </form>
    </SectionPanel>
</template>
