<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import ConfirmAction from '@/Components/ConfirmAction.vue';
import EmptyState from '@/Components/EmptyState.vue';
import IntervalToggle from '@/Components/IntervalToggle.vue';
import ModalDialog from '@/Components/ModalDialog.vue';
import PlanCard from '@/Components/PlanCard.vue';
import SectionPanel from '@/Components/SectionPanel.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import TextField from '@/Components/TextField.vue';
import { formatDate, formatDateTime, formatMoney, formatNumber, label } from '@/Composables/format';
import { useWorkspace } from '@/Composables/useWorkspace';
import AppLayout from '@/Layouts/AppLayout.vue';
import type { Interval, Plan, Usage } from '@/Types';

interface Invoice { id: string; number: string; plan: string; status: string; amount_minor: number; currency: string; created_at: string; paid_at: string | null }
interface Profile { name: string; phone: string; address: string; city: string; postcode: string; country: string }
const props = defineProps<{
    subscription: { plan: Plan; status: string; interval: Interval; period_end: string; grace_ends_at: string | null; cancel_at_period_end: boolean; pending_plan: string | null };
    plans: Plan[]; usage: Usage; credits: { id: number; type: string; amount: number; balance_after: number; description: string; created_at: string }[]; invoices: Invoice[];
    payments: { id: string; gateway: string; gateway_reference: string | null; amount_minor: number; refunded_minor: number; currency: string; status: string; paid_at: string | null }[];
    gateways: string[]; profile: Profile | null;
}>();
const { can } = useWorkspace();
const manage = can('billing.manage');
const interval = ref<Interval>(props.subscription.interval);
const change = (plan: Plan): void => router.post('/billing/change', { plan: plan.code, interval: interval.value }, { preserveScroll: true });
const paying = ref<Invoice | null>(null);
const manual = useForm({ reference: '' });
const pay = (invoice: Invoice, gateway: string): void => router.post(`/billing/invoices/${invoice.id}/checkout`, { gateway });
const submitManual = (): void => { if (paying.value) manual.post(`/billing/invoices/${paying.value.id}/manual`, { onSuccess: () => { paying.value = null; manual.reset(); } }); };
const profile = useForm<Profile>(props.profile ?? { name: '', phone: '', address: '', city: '', postcode: '', country: 'Bangladesh' });
const fields: [keyof Profile, string][] = [['name', 'Name or company'], ['phone', 'Phone'], ['address', 'Address'], ['city', 'City'], ['postcode', 'Postcode'], ['country', 'Country']];
</script>

<template>
    <AppLayout title="Billing">
        <SectionPanel :title="`${subscription.plan.name} plan`">
            <template #actions><StatusBadge :status="subscription.status" /></template>
            <p>{{ subscription.cancel_at_period_end ? 'Ends' : 'Current period ends' }} {{ formatDate(subscription.period_end) }}.<template v-if="subscription.grace_ends_at"> Pay by {{ formatDate(subscription.grace_ends_at) }} to keep your plan.</template><template v-if="subscription.pending_plan"> Changes to {{ subscription.pending_plan }} after that.</template></p>
            <p class="mt-1 text-muted">Plans do not renew by card. We create an invoice, and you pay it before the period ends.</p>
            <div v-if="manage && subscription.plan.monthly_price_minor > 0" class="mt-4 flex flex-wrap gap-3">
                <AppButton @click="router.post('/billing/renew', {}, { preserveScroll: true })">Pay for the next period</AppButton>
                <AppButton v-if="subscription.cancel_at_period_end" variant="secondary" @click="router.post('/billing/resume', {}, { preserveScroll: true })">Keep my plan</AppButton>
                <ConfirmAction v-else url="/billing/cancel" label="Cancel plan" title="Cancel your plan?" text="You keep access until the period ends. After that, automation and publishing stop, but your content stays." />
            </div>
        </SectionPanel>
        <SectionPanel title="Invoices" flush>
            <table v-if="invoices.length" class="data-table"><thead><tr><th>Invoice</th><th>Plan</th><th>Status</th><th>Date</th><th class="num">Amount</th><th><span class="sr-only">Actions</span></th></tr></thead><tbody><tr v-for="i in invoices" :key="i.id"><td class="whitespace-nowrap">{{ i.number }}</td><td>{{ i.plan }}</td><td><StatusBadge :status="i.status" /></td><td class="whitespace-nowrap">{{ formatDate(i.created_at) }}</td><td class="num">{{ formatMoney(i.amount_minor, i.currency) }}</td><td class="text-right"><AppButton v-if="manage && i.status === 'open'" @click="paying = i">Pay</AppButton></td></tr></tbody></table>
            <EmptyState v-else title="No invoices yet" />
        </SectionPanel>
        <section v-if="manage"><div class="mb-4 flex flex-wrap items-center justify-between gap-3"><h2 class="text-base">Change plan</h2><IntervalToggle v-model="interval" /></div>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4"><PlanCard v-for="plan in plans" :key="plan.id" :plan="plan" :interval="interval"><p v-if="plan.code === subscription.plan.code && interval === subscription.interval" class="font-medium text-ok">Your plan</p><AppButton v-else variant="secondary" class="w-full" @click="change(plan)">Switch to {{ plan.name }}</AppButton></PlanCard></div>
            <p class="mt-3 text-muted">Upgrades start a new full period when you pay. Downgrades start when the current period ends. Unused credits do not carry over.</p></section>
        <div class="grid items-start gap-6 lg:grid-cols-2">
            <SectionPanel title="Credit history" flush><div class="max-h-96 overflow-y-auto"><table class="data-table"><thead><tr><th>Activity</th><th class="num">Credits</th><th class="num">Balance</th></tr></thead><tbody><tr v-for="c in credits" :key="c.id"><td>{{ c.description }}<span class="block text-muted">{{ formatDateTime(c.created_at) }}</span></td><td class="num">{{ c.amount > 0 ? '+' : '' }}{{ formatNumber(c.amount) }}</td><td class="num">{{ formatNumber(c.balance_after) }}</td></tr></tbody></table></div></SectionPanel>
            <SectionPanel title="Usage this month"><dl class="space-y-2"><div v-for="(value, key) in usage" :key="key" class="flex justify-between gap-4"><dt class="text-muted">{{ label(String(key)) }}</dt><dd class="tabular-nums">{{ formatNumber(value) }}</dd></div></dl><p v-if="!Object.keys(usage).length" class="text-muted">Nothing used yet this month.</p></SectionPanel>
        </div>
        <SectionPanel v-if="payments.length" title="Payments" flush><table class="data-table"><thead><tr><th>Date</th><th>Method</th><th>Reference</th><th>Status</th><th class="num">Amount</th></tr></thead><tbody><tr v-for="p in payments" :key="p.id"><td>{{ formatDate(p.paid_at) }}</td><td>{{ label(p.gateway) }}</td><td>{{ p.gateway_reference ?? '–' }}</td><td><StatusBadge :status="p.status" /></td><td class="num">{{ formatMoney(p.amount_minor, p.currency) }}<span v-if="p.refunded_minor" class="block text-muted">{{ formatMoney(p.refunded_minor, p.currency) }} refunded</span></td></tr></tbody></table></SectionPanel>
        <SectionPanel v-if="manage" title="Billing details" text="Online payment needs these. We never see or store card numbers.">
            <form @submit.prevent="profile.put('/billing/profile', { preserveScroll: true })"><div class="grid gap-4 sm:grid-cols-2"><TextField v-for="[key, text] in fields" :key="key" v-model="profile[key]" :label="text" required :maxlength="120" :error="profile.errors[key]" /></div><AppButton type="submit" class="mt-4" :busy="profile.processing">Save details</AppButton></form>
        </SectionPanel>
        <ModalDialog :model-value="paying !== null" title="Pay invoice" @update:model-value="paying = null">
            <template v-if="paying"><p>{{ paying.number }}: <strong>{{ formatMoney(paying.amount_minor, paying.currency) }}</strong></p>
                <div class="mt-4 flex flex-wrap gap-3"><AppButton v-for="g in gateways.filter((x) => x !== 'manual')" :key="g" :disabled="!props.profile" @click="pay(paying, g)">Pay with {{ g === 'sslcommerz' ? 'card, bKash or bank (SSLCommerz)' : label(g) }}</AppButton></div>
                <p v-if="!props.profile" class="mt-2 text-muted">Save your billing details below first to pay online.</p>
                <form class="mt-5 space-y-3 border-t border-line pt-5" @submit.prevent="submitManual"><TextField v-model="manual.reference" label="Already sent a bank transfer? Enter its reference" required :maxlength="60" :error="manual.errors.reference" /><AppButton type="submit" variant="secondary" :busy="manual.processing">Send for review</AppButton></form></template>
        </ModalDialog>
    </AppLayout>
</template>
