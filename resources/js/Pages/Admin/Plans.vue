<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import CheckField from '@/Components/CheckField.vue';
import ModalDialog from '@/Components/ModalDialog.vue';
import SectionPanel from '@/Components/SectionPanel.vue';
import TextField from '@/Components/TextField.vue';
import { formatMoney, formatNumber } from '@/Composables/format';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import type { Plan } from '@/Types';

defineProps<{ plans: Plan[] }>();
type PlanFields = Omit<Plan, 'id'>;
type NumericKey = { [K in keyof PlanFields]: PlanFields[K] extends number ? K : never }[keyof PlanFields];
const blank: PlanFields = { code: '', name: '', description: '', currency: 'BDT', monthly_price_minor: 0, annual_price_minor: 0, trial_days: 0, max_channels: 1, max_members: 1, daily_video_limit: 1, monthly_credits: 100, storage_limit_mb: 1024, max_video_duration_seconds: 60, max_concurrent_jobs: 1, analytics_access: false, mcp_access: false, allowed_providers: null, features: null, is_active: true, sort_order: 0 };
const open = ref(false);
const editing = ref<Plan | null>(null);
const form = useForm<PlanFields>({ ...blank });
const numbers: [NumericKey, string][] = [['monthly_price_minor', 'Monthly price (smallest unit)'], ['annual_price_minor', 'Yearly price (smallest unit)'], ['trial_days', 'Trial days'], ['monthly_credits', 'Credits a month'], ['max_channels', 'Channels'], ['max_members', 'Team members'], ['daily_video_limit', 'Videos a day'], ['max_video_duration_seconds', 'Longest video (seconds)'], ['max_concurrent_jobs', 'Jobs at once'], ['storage_limit_mb', 'Storage (MB)'], ['sort_order', 'Position']];
const edit = (plan: Plan | null): void => { editing.value = plan; const { id: _id, ...fields } = plan ?? { id: '', ...blank }; Object.assign(form, fields); form.clearErrors(); open.value = true; };
const save = (): void => { const options = { preserveScroll: true, onSuccess: () => { open.value = false; } }; if (editing.value) form.put(`/admin/plans/${editing.value.id}`, options); else form.post('/admin/plans', options); };
</script>

<template>
    <AdminLayout title="Plans" text="Limits change at once for everyone on the plan. New prices apply from the next invoice.">
        <template #actions><AppButton @click="edit(null)">Add plan</AppButton></template>
        <SectionPanel title="All plans" flush><table class="data-table"><thead><tr><th>Plan</th><th class="num">Monthly</th><th class="num">Yearly</th><th class="num">Credits</th><th class="num">Videos a day</th><th>On sale</th><th><span class="sr-only">Actions</span></th></tr></thead><tbody><tr v-for="p in plans" :key="p.id"><td>{{ p.name }}<span class="block text-muted">{{ p.code }}</span></td><td class="num">{{ formatMoney(p.monthly_price_minor, p.currency) }}</td><td class="num">{{ formatMoney(p.annual_price_minor, p.currency) }}</td><td class="num">{{ formatNumber(p.monthly_credits) }}</td><td class="num">{{ p.daily_video_limit }}</td><td>{{ p.is_active ? 'Yes' : 'No' }}</td><td class="text-right"><button type="button" class="link" @click="edit(p)">Edit</button></td></tr></tbody></table></SectionPanel>
        <ModalDialog v-model="open" :title="editing ? `Edit ${editing.name}` : 'Add plan'"><form class="space-y-4" @submit.prevent="save">
            <div class="grid gap-4 sm:grid-cols-2"><TextField v-model="form.name" label="Name" required :error="form.errors.name" /><TextField v-model="form.code" label="Code" required :error="form.errors.code" /><TextField v-model="form.currency" label="Currency" required :maxlength="3" :error="form.errors.currency" /><TextField v-for="[key, text] in numbers" :key="key" v-model.number="form[key]" :label="text" type="number" :min="0" required :error="form.errors[key]" /></div>
            <TextField v-model="form.description" label="Description" :rows="2" :maxlength="500" :error="form.errors.description" /><CheckField v-model="form.analytics_access" label="Analytics" /><CheckField v-model="form.mcp_access" label="API and MCP access" /><CheckField v-model="form.is_active" label="On sale" /><AppButton type="submit" :busy="form.processing">Save plan</AppButton></form></ModalDialog>
    </AdminLayout>
</template>
