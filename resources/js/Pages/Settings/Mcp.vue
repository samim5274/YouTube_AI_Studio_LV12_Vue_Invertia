<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import ConfirmAction from '@/Components/ConfirmAction.vue';
import EmptyState from '@/Components/EmptyState.vue';
import SectionPanel from '@/Components/SectionPanel.vue';
import SelectField from '@/Components/SelectField.vue';
import TextField from '@/Components/TextField.vue';
import { formatDate, formatDateTime } from '@/Composables/format';
import AppLayout from '@/Layouts/AppLayout.vue';

defineProps<{ endpoint: string; allowed: boolean; scopes: string[]; newToken: string | null; clients: { id: string; name: string; user: string | null; prefix: string | null; scopes: string[]; expires_at: string | null; last_used_at: string | null }[] }>();
const form = useForm({ name: '', scopes: ['account:read', 'channels:read', 'content:read'] as string[], days: 90 });
const copied = ref(false);
const copy = async (text: string): Promise<void> => { try { await navigator.clipboard.writeText(text); copied.value = true; } catch { copied.value = false; } };
const describe: Record<string, string> = {
    'account:read': 'See the workspace and its usage', 'channels:read': 'See channels', 'analytics:read': 'See analytics', 'content:read': 'See videos and jobs', 'content:write': 'Make videos (uses credits)',
    'publishing:write': 'Publish to YouTube', 'automation:read': 'See automation', 'automation:write': 'Change automation', 'billing:read': 'See plan and credits',
};
</script>

<template>
    <AppLayout title="API and MCP" text="Let an AI assistant or your own software work in this workspace.">
        <div v-if="newToken" class="panel border-ok p-5"><h2 class="text-base">Your new token</h2><p>Copy it now. It will not be shown again.</p><code class="mt-3 block rounded-md bg-sunken p-3 font-mono break-all">{{ newToken }}</code><AppButton class="mt-3" variant="secondary" @click="copy(newToken)">{{ copied ? 'Copied' : 'Copy token' }}</AppButton></div>
        <SectionPanel title="Connect"><p>MCP address</p><code class="mt-1 block rounded-md bg-sunken p-3 font-mono break-all">{{ endpoint }}</code><p class="mt-2 text-muted">Send the token as an <code>Authorization: Bearer</code> header.</p></SectionPanel>
        <SectionPanel v-if="allowed" title="New token">
            <form class="space-y-4" @submit.prevent="form.post('/settings/mcp', { preserveScroll: true, onSuccess: () => { form.reset(); copied = false; } })"><div class="grid gap-4 sm:grid-cols-2"><TextField v-model="form.name" label="What is it for?" required :maxlength="100" :error="form.errors.name" /><SelectField v-model="form.days" label="Expires after" :options="[{ value: 30, label: '30 days' }, { value: 90, label: '90 days' }, { value: 365, label: '1 year' }]" /></div>
                <fieldset><legend class="font-medium">It may</legend><div class="mt-2 grid gap-2 sm:grid-cols-2"><label v-for="s in scopes" :key="s" class="flex items-center gap-2"><input v-model="form.scopes" type="checkbox" :value="s" class="size-4 accent-accent">{{ describe[s] ?? s }}</label></div><p v-if="form.errors.scopes" class="mt-1 text-bad" role="alert">{{ form.errors.scopes }}</p></fieldset>
                <AppButton type="submit" :busy="form.processing">Create token</AppButton></form>
        </SectionPanel>
        <p v-else class="panel px-4 py-3">Your plan does not include API and MCP access.</p>
        <SectionPanel title="Active tokens" flush><table v-if="clients.length" class="data-table"><thead><tr><th>Name</th><th>Access</th><th>Last used</th><th>Expires</th><th><span class="sr-only">Actions</span></th></tr></thead><tbody><tr v-for="c in clients" :key="c.id"><td>{{ c.name }}<span class="block text-muted">{{ c.prefix }}…, {{ c.user }}</span></td><td class="max-w-xs">{{ c.scopes.join(', ') }}</td><td class="whitespace-nowrap">{{ c.last_used_at ? formatDateTime(c.last_used_at) : 'Never' }}</td><td class="whitespace-nowrap">{{ formatDate(c.expires_at) }}</td><td class="text-right"><ConfirmAction :url="`/settings/mcp/${c.id}`" method="delete" label="Revoke" :title="`Revoke ${c.name}?`" text="Anything using this token stops working right away." /></td></tr></tbody></table><EmptyState v-else title="No tokens yet" /></SectionPanel>
    </AppLayout>
</template>
