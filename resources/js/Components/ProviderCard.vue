<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppButton from './AppButton.vue';
import CheckField from './CheckField.vue';
import SectionPanel from './SectionPanel.vue';
import SelectField from './SelectField.vue';
import StatusBadge from './StatusBadge.vue';
import TextField from './TextField.vue';
import { formatDateTime, label } from '@/Composables/format';

export interface ProviderSettings {
    id: string; code: string; name: string; allowed: boolean; platform_available: boolean; mode: 'platform' | 'byok'; enabled: boolean; priority: number; key_last4: string | null; models: Record<string, string>;
    commercial_use: boolean; test_status: string | null; last_tested_at: string | null; available_models: { code: string; capability: string; is_default: boolean }[];
}
const props = defineProps<{ provider: ProviderSettings }>();
const capabilities = [...new Set(props.provider.available_models.map((m) => m.capability))];
const form = useForm({ mode: props.provider.mode, api_key: '', enabled: props.provider.enabled, priority: props.provider.priority, commercial_use: props.provider.commercial_use, models: { ...Object.fromEntries(capabilities.map((c) => [c, ''])), ...props.provider.models } as Record<string, string> });
const save = (): void => { form.transform((d) => ({ ...d, api_key: d.api_key || null, models: Object.fromEntries(Object.entries(d.models).filter(([, v]) => v)) })).put(`/settings/providers/${props.provider.id}`, { preserveScroll: true, onSuccess: () => form.reset('api_key') }); };
const testing = ref(false);
const test = (): void => router.post(`/settings/providers/${props.provider.id}/test`, {}, { preserveScroll: true, onStart: () => (testing.value = true), onFinish: () => (testing.value = false) });
const options = (capability: string) => [{ value: '', label: 'Recommended' }, ...props.provider.available_models.filter((m) => m.capability === capability).map((m) => ({ value: m.code, label: m.code }))];
</script>

<template>
    <SectionPanel :title="provider.name" :text="capabilities.map(label).join(', ')">
        <template #actions><span v-if="provider.test_status"><StatusBadge :status="provider.test_status" /> <span class="text-muted">{{ formatDateTime(provider.last_tested_at) }}</span></span></template>
        <p v-if="!provider.allowed" class="text-muted">Not included in your plan.</p>
        <form v-else class="space-y-4" @submit.prevent="save">
            <div class="grid gap-4 sm:grid-cols-2">
                <SelectField v-model="form.mode" label="Whose account pays?" :options="[{ value: 'platform', label: provider.platform_available ? 'Use my credits' : 'Use my credits (not available yet)' }, { value: 'byok', label: 'My own API key' }]" :error="form.errors.mode" />
                <TextField v-if="form.mode === 'byok'" v-model="form.api_key" label="API key" type="password" autocomplete="off" :hint="provider.key_last4 ? `Saved key ends in ${provider.key_last4}. Enter a new one to replace it.` : 'Stored encrypted. It is never shown again.'" :error="form.errors.api_key" />
                <TextField v-model.number="form.priority" label="Order" type="number" :min="1" :max="99" hint="Lower numbers are tried first." :error="form.errors.priority" />
                <SelectField v-for="c in capabilities" :key="c" v-model="form.models[c]" :label="`${label(c)} model`" :options="options(c)" />
            </div>
            <CheckField v-if="form.mode === 'byok'" v-model="form.commercial_use" label="My account with this provider allows commercial use" hint="Check your provider's plan and terms. Videos cannot be published without this." />
            <CheckField v-model="form.enabled" label="Use this provider" />
            <div class="flex flex-wrap gap-3"><AppButton type="submit" :busy="form.processing">Save</AppButton><AppButton variant="secondary" :busy="testing" @click="test">Test connection</AppButton></div>
        </form>
    </SectionPanel>
</template>
