<script setup lang="ts">
import PaginationNav from '@/Components/PaginationNav.vue';
import SearchForm from '@/Components/SearchForm.vue';
import SectionPanel from '@/Components/SectionPanel.vue';
import { formatDate, formatDateTime } from '@/Composables/format';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import type { Paginated } from '@/Types';

defineProps<{ search: string; users: Paginated<{ id: number; name: string; email: string; verified: boolean; two_factor: boolean; admin: boolean; workspaces: number; last_login_at: string | null; deletion_requested_at: string | null }> }>();
</script>

<template>
    <AdminLayout title="Users"><SearchForm url="/admin/users" :value="search" label="Search name or email" />
        <SectionPanel :title="`${users.total} users`" flush><table class="data-table"><thead><tr><th>User</th><th>Email confirmed</th><th>Two-step login</th><th class="num">Workspaces</th><th>Last login</th></tr></thead><tbody><tr v-for="u in users.data" :key="u.id"><td>{{ u.name }}<span v-if="u.admin" class="text-accent"> (admin)</span><span class="block text-muted">{{ u.email }}</span><span v-if="u.deletion_requested_at" class="block text-warn">Asked for deletion {{ formatDate(u.deletion_requested_at) }}</span></td><td>{{ u.verified ? 'Yes' : 'No' }}</td><td>{{ u.two_factor ? 'On' : 'Off' }}</td><td class="num">{{ u.workspaces }}</td><td class="whitespace-nowrap">{{ formatDateTime(u.last_login_at) }}</td></tr></tbody></table><PaginationNav :page="users" /></SectionPanel></AdminLayout>
</template>
