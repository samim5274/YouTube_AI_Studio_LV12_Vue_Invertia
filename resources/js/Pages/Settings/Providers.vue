<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import CheckField from '@/Components/CheckField.vue';
import ProviderCard, { type ProviderSettings } from '@/Components/ProviderCard.vue';
import SectionPanel from '@/Components/SectionPanel.vue';
import SelectField from '@/Components/SelectField.vue';
import TextField from '@/Components/TextField.vue';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps<{ providers: ProviderSettings[]; voices: { id: string; name: string; provider: string; voice_id: string; language: string; is_default: boolean }[]; styles: Record<string, string> }>();
const voice = useForm({ name: '', provider: 'elevenlabs', voice_id: '', language: 'bn', is_default: false });
const keys: [string, string][] = [['topics', 'Finding topics'], ['research', 'Research'], ['script', 'Writing scripts'], ['metadata', 'Titles and descriptions']];
const styles = useForm({ styles: Object.fromEntries(keys.map(([k]) => [k, props.styles[k] ?? ''])) as Record<string, string> });
</script>

<template>
    <AppLayout title="AI providers" text="Pay with credits, or connect your own accounts. If one provider fails, the next with the same payment method takes over.">
        <ProviderCard v-for="p in providers" :key="p.id" :provider="p" />
        <SectionPanel title="Voices" text="Copy a voice ID from ElevenLabs. Use only voices you have the right to use commercially.">
            <ul v-if="voices.length" class="mb-5 space-y-2"><li v-for="v in voices" :key="v.id" class="flex flex-wrap justify-between gap-3"><span>{{ v.name }} <span class="text-muted">{{ v.language }}, {{ v.voice_id }}{{ v.is_default ? ', default' : '' }}</span></span><button type="button" class="link" @click="router.delete(`/settings/voices/${v.id}`, { preserveScroll: true })">Remove</button></li></ul>
            <form class="space-y-4" @submit.prevent="voice.post('/settings/voices', { preserveScroll: true, onSuccess: () => voice.reset() })"><div class="grid gap-4 sm:grid-cols-3"><TextField v-model="voice.name" label="Name" required :maxlength="80" :error="voice.errors.name" /><TextField v-model="voice.voice_id" label="Voice ID" required :maxlength="64" :error="voice.errors.voice_id" /><SelectField v-model="voice.language" label="Language" :options="[{ value: 'bn', label: 'বাংলা' }, { value: 'en', label: 'English' }, { value: 'hi', label: 'हिन्दी' }, { value: 'es', label: 'Español' }, { value: 'ar', label: 'العربية' }]" :error="voice.errors.language" /></div><CheckField v-model="voice.is_default" label="Use as the default voice" /><AppButton type="submit" variant="secondary" :busy="voice.processing">Add voice</AppButton></form>
        </SectionPanel>
        <SectionPanel title="Style notes" text="Extra guidance for the AI, such as tone or phrases to avoid. The safety rules always apply on top.">
            <form class="space-y-4" @submit.prevent="styles.put('/settings/styles', { preserveScroll: true })"><TextField v-for="[key, text] in keys" :key="key" v-model="styles.styles[key]" :label="text" :rows="2" :maxlength="2000" /><AppButton type="submit" :busy="styles.processing">Save notes</AppButton></form>
        </SectionPanel>
    </AppLayout>
</template>
