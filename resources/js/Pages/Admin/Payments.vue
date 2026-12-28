<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import ModalDialog from '@/Components/ModalDialog.vue';
import PaginationNav from '@/Components/PaginationNav.vue';
import SectionPanel from '@/Components/SectionPanel.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import TextField from '@/Components/TextField.vue';
import { formatDateTime, formatMoney, label } from '@/Composables/format';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import type { Paginated } from '@/Types';

interface Payment { id: string; gateway: string; gateway_reference: string | null; amount_minor: number; refunded_minor: number; currency: string; status: string; tenant: string | null; invoice: string | null }
interface Transaction { id: string; tenant: string | null; gateway: string; status: string; reason: string | null; reference: string | null; invoice: string | null; amount_minor: number | null; currency: string | null; at: string | null }
defineProps<{ transactions: Paginated<Transaction>; payments: Payment[] }>();
const review = (t: Transaction, approve: boolean): void => router.post(`/admin/payments/${t.id}/review`, { approve }, { preserveScroll: true });
const refunding = ref<Payment | null>(null);
const form = useForm({ amount_minor: 0, reason: '', reference: '' });
const open = (p: Payment): void => { refunding.value = p; form.reset(); form.amount_minor = p.amount_minor - p.refunded_minor; };
const refund = (): void => { if (refunding.value) form.post(`/admin/payments/${refunding.value.id}/refund`, { preserveScroll: true, onSuccess: () => (refunding.value = null) }); };
const money = (amount: number | null, currency: string | null): string => (amount !== null && currency ? formatMoney(amount, currency) : '–');
</script>

<template>
    <AdminLayout title="Payments">
        <SectionPanel title="Transactions" text="Approve a manual transfer only after you see the money in your bank account." flush><table class="data-table"><thead><tr><th>Workspace</th><th>Method</th><th>Status</th><th>Reference</th><th class="num">Amount</th><th>Time</th><th><span class="sr-only">Actions</span></th></tr></thead><tbody><tr v-for="t in transactions.data" :key="t.id"><td>{{ t.tenant }}<span class="block text-muted">{{ t.invoice }}</span></td><td>{{ label(t.gateway) }}</td><td><StatusBadge :status="t.status" /><span v-if="t.reason" class="block max-w-xs text-muted">{{ t.reason }}</span></td><td>{{ t.reference ?? '–' }}</td><td class="num">{{ money(t.amount_minor, t.currency) }}</td><td class="whitespace-nowrap">{{ formatDateTime(t.at) }}</td><td><div v-if="t.status === 'pending_review'" class="flex gap-3"><button type="button" class="link" @click="review(t, true)">Approve</button><button type="button" class="link" @click="review(t, false)">Reject</button></div></td></tr></tbody></table><p v-if="!transactions.data.length" class="p-5 text-muted">No transactions yet.</p><PaginationNav :page="transactions" /></SectionPanel>
        <SectionPanel title="Completed payments" flush><table class="data-table"><thead><tr><th>Workspace</th><th>Method</th><th>Reference</th><th>Status</th><th class="num">Amount</th><th class="num">Refunded</th><th><span class="sr-only">Actions</span></th></tr></thead><tbody><tr v-for="p in payments" :key="p.id"><td>{{ p.tenant }}<span class="block text-muted">{{ p.invoice }}</span></td><td>{{ label(p.gateway) }}</td><td>{{ p.gateway_reference }}</td><td><StatusBadge :status="p.status" /></td><td class="num">{{ money(p.amount_minor, p.currency) }}</td><td class="num">{{ money(p.refunded_minor, p.currency) }}</td><td><button v-if="p.refunded_minor < p.amount_minor" type="button" class="link" @click="open(p)">Record refund</button></td></tr></tbody></table><p v-if="!payments.length" class="p-5 text-muted">No payments yet.</p></SectionPanel>
        <ModalDialog :model-value="refunding !== null" title="Record a refund" @update:model-value="refunding = null"><form v-if="refunding" class="space-y-4" @submit.prevent="refund"><p class="text-muted">This only records the refund. Send the money in the gateway's own panel first.</p><TextField v-model.number="form.amount_minor" :label="`Amount in the smallest unit of ${refunding.currency}`" type="number" :min="1" :max="refunding.amount_minor - refunding.refunded_minor" required :hint="money(form.amount_minor || 0, refunding.currency)" :error="form.errors.amount_minor" /><TextField v-model="form.reason" label="Reason" required :maxlength="200" :error="form.errors.reason" /><TextField v-model="form.reference" label="Gateway refund reference" :maxlength="120" :error="form.errors.reference" /><AppButton type="submit" :busy="form.processing">Record refund</AppButton></form></ModalDialog>
    </AdminLayout>
</template>
