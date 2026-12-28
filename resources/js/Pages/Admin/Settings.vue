<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import AdminProviderForm, { type AdminProvider } from '@/Components/AdminProviderForm.vue';
import AppButton from '@/Components/AppButton.vue';
import SectionPanel from '@/Components/SectionPanel.vue';
import TextField from '@/Components/TextField.vue';
import { label } from '@/Composables/format';
import AdminLayout from '@/Layouts/AdminLayout.vue';

const props = defineProps<{ creditCosts: Record<string, number>; providers: AdminProvider[] }>();
const form = useForm({ credit_costs: { ...props.creditCosts } });
</script>

<template>
    <AdminLayout title="Platform settings">
        <SectionPanel title="Credit prices" text="What each step costs a customer who uses platform keys. AI steps are free of credits when they use their own key."><form @submit.prevent="form.put('/admin/settings', { preserveScroll: true })"><div class="grid gap-4 sm:grid-cols-3"><TextField v-for="(_, key) in form.credit_costs" :key="key" v-model.number="form.credit_costs[key]" :label="label(String(key))" type="number" :min="0" required :error="(form.errors as Record<string, string | undefined>)[`credit_costs.${key}`]" /></div><AppButton type="submit" class="mt-4" :busy="form.processing">Save prices</AppButton></form></SectionPanel>
        <AdminProviderForm v-for="p in providers" :key="p.id" :provider="p" />
    </AdminLayout>
</template>
