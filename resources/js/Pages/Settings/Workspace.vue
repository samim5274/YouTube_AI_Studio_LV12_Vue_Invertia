<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import SectionPanel from '@/Components/SectionPanel.vue';
import SelectField from '@/Components/SelectField.vue';
import TextField from '@/Components/TextField.vue';
import { formatDateTime, formatNumber, label } from '@/Composables/format';
import AppLayout from '@/Layouts/AppLayout.vue';
import type { Usage } from '@/Types';

const props = defineProps<{ name: string; usage: Usage; storage: { used_mb: number; limit_mb: number }; grants: { id: string; reason: string; expires_at: string }[] }>();
const rename = useForm({ name: props.name });
const create = useForm({ name: '' });
const support = useForm({ reason: '', hours: 24 });
</script>

<template>
    <AppLayout title="Workspace">
        <SectionPanel title="Name"><form class="flex flex-wrap items-start gap-3" @submit.prevent="rename.put('/settings/workspace', { preserveScroll: true })"><TextField v-model="rename.name" label="Workspace name" class="w-full max-w-sm" required :maxlength="80" :error="rename.errors.name" /><AppButton type="submit" class="sm:mt-6" :busy="rename.processing">Save name</AppButton></form></SectionPanel>
        <SectionPanel title="Usage"><p>{{ formatNumber(storage.used_mb) }} MB of {{ formatNumber(storage.limit_mb) }} MB storage</p><progress class="mt-2 h-2 w-full max-w-sm accent-accent" :value="storage.used_mb" :max="Math.max(1, storage.limit_mb)">{{ storage.used_mb }} MB</progress><dl class="mt-4 max-w-sm space-y-1"><div v-for="(value, key) in usage" :key="key" class="flex justify-between"><dt class="text-muted">{{ label(String(key)) }}</dt><dd class="tabular-nums">{{ formatNumber(value) }}</dd></div></dl></SectionPanel>
        <SectionPanel title="Support access" text="Our support team cannot see your videos unless you allow it here. Every view is written to your activity log.">
            <ul v-if="grants.length" class="mb-4 space-y-2"><li v-for="g in grants" :key="g.id" class="flex flex-wrap justify-between gap-3"><span>{{ g.reason }}, until {{ formatDateTime(g.expires_at) }}</span><button type="button" class="link" @click="router.delete(`/settings/support-access/${g.id}`, { preserveScroll: true })">End access</button></li></ul>
            <form class="grid items-start gap-4 sm:grid-cols-[1fr_10rem_auto]" @submit.prevent="support.post('/settings/support-access', { preserveScroll: true, onSuccess: () => support.reset() })"><TextField v-model="support.reason" label="What should they look at?" required :maxlength="200" :error="support.errors.reason" /><SelectField v-model="support.hours" label="For how long" :options="[{ value: 4, label: '4 hours' }, { value: 24, label: '1 day' }, { value: 72, label: '3 days' }]" /><AppButton type="submit" class="sm:mt-6" variant="secondary" :busy="support.processing">Allow access</AppButton></form>
        </SectionPanel>
        <SectionPanel title="Another workspace" text="Each workspace has its own channels, team and plan."><form class="flex flex-wrap items-start gap-3" @submit.prevent="create.post('/workspaces')"><TextField v-model="create.name" label="New workspace name" class="w-full max-w-sm" required :maxlength="80" :error="create.errors.name" /><AppButton type="submit" class="sm:mt-6" variant="secondary" :busy="create.processing">Create workspace</AppButton></form></SectionPanel>
    </AppLayout>
</template>
