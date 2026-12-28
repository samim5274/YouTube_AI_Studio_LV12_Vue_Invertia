<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import ProjectTable from '@/Components/ProjectTable.vue';
import SectionPanel from '@/Components/SectionPanel.vue';
import StatList from '@/Components/StatList.vue';
import TextField from '@/Components/TextField.vue';
import { formatDate, formatDateTime, formatNumber, label } from '@/Composables/format';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import type { ProjectRow } from '@/Types';

const props = defineProps<{ tenant: { id: string; name: string; status: string; credits: number; owner: string; plan: string | null; subscription: string | null; period_end: string | null }; counts: { projects: number; published: number }; grant: { reason: string; expires_at: string } | null; projects: ProjectRow[] | null }>();
const url = `/admin/tenants/${props.tenant.id}`;
// The ID makes a double click add the credits once.
const credits = useForm({ credits: 100, reason: '', request_id: crypto.randomUUID() as string });
const status = useForm({ status: props.tenant.status === 'active' ? 'suspended' : 'active', reason: '' });
const addCredits = (): void => credits.patch(url, { preserveScroll: true, onSuccess: () => { credits.reset('reason'); credits.request_id = crypto.randomUUID(); } });
const setStatus = (): void => status.patch(url, { preserveScroll: true, onSuccess: () => { status.reason = ''; status.status = props.tenant.status === 'active' ? 'suspended' : 'active'; } });
</script>

<template>
    <AdminLayout :title="tenant.name" :text="`Owner: ${tenant.owner}`">
        <StatList :items="[{ label: 'Status', value: label(tenant.status) }, { label: 'Plan', value: tenant.plan ?? 'None', note: tenant.period_end ? `${label(tenant.subscription)}, until ${formatDate(tenant.period_end)}` : undefined }, { label: 'Credits', value: formatNumber(tenant.credits) }, { label: 'Videos', value: formatNumber(counts.projects) }, { label: 'Published', value: formatNumber(counts.published) }]" />
        <div class="grid items-start gap-6 lg:grid-cols-2">
            <SectionPanel title="Add credits"><form class="space-y-4" @submit.prevent="addCredits"><TextField v-model.number="credits.credits" label="Credits" type="number" :min="1" required :error="credits.errors.credits" /><TextField v-model="credits.reason" label="Reason" required :maxlength="200" :error="credits.errors.reason" /><AppButton type="submit" :busy="credits.processing">Add credits</AppButton></form></SectionPanel>
            <SectionPanel :title="tenant.status === 'active' ? 'Suspend workspace' : 'Reactivate workspace'" text="Suspension blocks sign-in to this workspace, its automation and its API tokens."><form class="space-y-4" @submit.prevent="setStatus"><TextField v-model="status.reason" label="Reason" required :maxlength="200" :error="status.errors.reason" /><AppButton type="submit" :variant="tenant.status === 'active' ? 'danger' : 'primary'" :busy="status.processing">{{ tenant.status === 'active' ? 'Suspend' : 'Reactivate' }}</AppButton></form></SectionPanel>
        </div>
        <SectionPanel v-if="grant && projects" title="Videos" :text="`The customer allowed access until ${formatDateTime(grant.expires_at)}: ${grant.reason}`" flush><ProjectTable :projects="projects" :linked="false" /></SectionPanel>
        <SectionPanel v-else title="Customer content"><p class="text-muted">Hidden. The customer can allow temporary support access under Workspace settings.</p></SectionPanel>
    </AdminLayout>
</template>
