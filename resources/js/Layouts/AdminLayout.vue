<script setup lang="ts">
import ShellLayout, { type NavGroup } from './ShellLayout.vue';

defineProps<{ title: string; text?: string }>();
const nav: NavGroup[] = [
    { title: 'Platform admin', items: [
        { label: 'Dashboard', href: '/admin' }, { label: 'Users', href: '/admin/users' }, { label: 'Workspaces', href: '/admin/tenants' }, { label: 'Payments', href: '/admin/payments' },
        { label: 'Plans', href: '/admin/plans' }, { label: 'Platform settings', href: '/admin/settings' }, { label: 'Audit log', href: '/admin/audit' },
    ] },
    { items: [{ label: 'Back to workspace', href: '/dashboard' }] },
];
</script>

<template>
    <ShellLayout :title="title" :text="text" :nav="nav"><template #actions><slot name="actions" /></template><slot /></ShellLayout>
</template>
