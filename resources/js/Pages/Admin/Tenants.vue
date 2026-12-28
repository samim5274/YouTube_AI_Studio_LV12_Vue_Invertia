<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import PaginationNav from '@/Components/PaginationNav.vue';
import SearchForm from '@/Components/SearchForm.vue';
import SectionPanel from '@/Components/SectionPanel.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { formatNumber } from '@/Composables/format';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import type { Paginated } from '@/Types';

defineProps<{ search: string; tenants: Paginated<{ id: string; name: string; owner: string; status: string; credits: number; members: number; plan: string | null; subscription: string | null }> }>();
</script>

<template>
    <AdminLayout title="Workspaces"><SearchForm url="/admin/tenants" :value="search" label="Search workspaces" />
        <SectionPanel :title="`${tenants.total} workspaces`" flush><table class="data-table"><thead><tr><th>Workspace</th><th>Status</th><th>Plan</th><th class="num">Members</th><th class="num">Credits</th></tr></thead><tbody><tr v-for="t in tenants.data" :key="t.id"><td><Link :href="`/admin/tenants/${t.id}`" class="link">{{ t.name }}</Link><span class="block text-muted">{{ t.owner }}</span></td><td><StatusBadge :status="t.status" /></td><td>{{ t.plan ?? 'None' }}<StatusBadge v-if="t.subscription" class="ml-2" :status="t.subscription" /></td><td class="num">{{ t.members }}</td><td class="num">{{ formatNumber(t.credits) }}</td></tr></tbody></table><PaginationNav :page="tenants" /></SectionPanel></AdminLayout>
</template>
