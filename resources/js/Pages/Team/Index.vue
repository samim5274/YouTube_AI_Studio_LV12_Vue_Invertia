<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import ConfirmAction from '@/Components/ConfirmAction.vue';
import SectionPanel from '@/Components/SectionPanel.vue';
import SelectField from '@/Components/SelectField.vue';
import TextField from '@/Components/TextField.vue';
import { formatDate, label } from '@/Composables/format';
import AppLayout from '@/Layouts/AppLayout.vue';
import type { Role } from '@/Types';

defineProps<{ members: { id: string; user_id: number; name: string; email: string; role: Role }[]; invitations: { id: string; email: string; role: string; expires_at: string }[]; roles: Role[]; limit: number }>();
const form = useForm({ email: '', role: 'editor' as Role });
const invite = (): void => form.post('/team/invitations', { preserveScroll: true, onSuccess: () => form.reset('email') });
const setRole = (id: string, event: Event): void => router.patch(`/team/${id}`, { role: (event.target as HTMLSelectElement).value }, { preserveScroll: true });
</script>

<template>
    <AppLayout title="Team" :text="`${members.length + invitations.length} of ${limit} seats used, including open invitations.`">
        <SectionPanel title="Invite someone" text="Admins manage everything. Editors make and publish videos. Analysts see content and analytics. Viewers only see content.">
            <form class="grid items-start gap-4 sm:grid-cols-[1fr_12rem_auto]" @submit.prevent="invite">
                <TextField v-model="form.email" label="Email" type="email" required :error="form.errors.email" />
                <SelectField v-model="form.role" label="Role" :options="roles.map((r) => ({ value: r, label: label(r) }))" :error="form.errors.role" />
                <AppButton type="submit" class="sm:mt-6" :busy="form.processing">Send invitation</AppButton>
            </form>
        </SectionPanel>
        <SectionPanel title="Members" flush>
            <table class="data-table">
                <thead><tr><th>Name</th><th>Role</th><th><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    <tr v-for="m in members" :key="m.id">
                        <td>{{ m.name }}<span class="block text-muted">{{ m.email }}</span></td>
                        <td><span v-if="m.role === 'owner'">Owner</span><select v-else class="control w-32" :aria-label="`Role for ${m.name}`" :value="m.role" @change="setRole(m.id, $event)"><option v-for="r in roles" :key="r" :value="r">{{ label(r) }}</option></select></td>
                        <td class="text-right"><ConfirmAction v-if="m.role !== 'owner'" :url="`/team/${m.id}`" method="delete" label="Remove" :title="`Remove ${m.name}?`" text="They lose access to this workspace right away, including any API tokens they created." /></td>
                    </tr>
                </tbody>
            </table>
        </SectionPanel>
        <SectionPanel v-if="invitations.length" title="Open invitations" flush>
            <table class="data-table">
                <thead><tr><th>Email</th><th>Role</th><th>Expires</th><th><span class="sr-only">Actions</span></th></tr></thead>
                <tbody><tr v-for="i in invitations" :key="i.id"><td>{{ i.email }}</td><td>{{ label(i.role) }}</td><td>{{ formatDate(i.expires_at) }}</td>
                    <td class="text-right"><button type="button" class="link" @click="router.delete(`/team/invitations/${i.id}`, { preserveScroll: true })">Withdraw</button></td></tr></tbody>
            </table>
        </SectionPanel>
    </AppLayout>
</template>
