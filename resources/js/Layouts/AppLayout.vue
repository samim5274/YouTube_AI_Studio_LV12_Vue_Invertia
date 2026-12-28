<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import ShellLayout, { type NavGroup } from './ShellLayout.vue';
import { formatNumber } from '@/Composables/format';
import { useWorkspace } from '@/Composables/useWorkspace';
import type { Permission } from '@/Types';

defineProps<{ title: string; text?: string }>();
const { workspace, workspaces, user, can } = useWorkspace();

type Entry = { label: string; href: string; needs?: Permission };
const studio: Entry[] = [
    { label: 'Overview', href: '/dashboard', needs: 'workspace.view' }, { label: 'Channels', href: '/channels', needs: 'content.view' }, { label: 'Content studio', href: '/content', needs: 'content.view' },
    { label: 'Niches', href: '/niches', needs: 'content.edit' }, { label: 'Production', href: '/projects', needs: 'content.view' }, { label: 'Publishing', href: '/publishing', needs: 'content.view' },
    { label: 'Automation', href: '/automation', needs: 'automation.manage' }, { label: 'Analytics', href: '/analytics', needs: 'analytics.view' },
];
const manage: Entry[] = [
    { label: 'Billing', href: '/billing', needs: 'billing.view' }, { label: 'Team', href: '/team', needs: 'team.manage' }, { label: 'Workspace', href: '/settings/workspace', needs: 'workspace.manage' },
    { label: 'AI providers', href: '/settings/providers', needs: 'credentials.manage' }, { label: 'API and MCP', href: '/settings/mcp', needs: 'mcp.manage' }, { label: 'Activity log', href: '/settings/audit', needs: 'audit.view' },
];
const account: Entry[] = [{ label: 'Profile', href: '/settings/profile' }, { label: 'Security', href: '/settings/security' }];
const allowed = (items: Entry[]) => items.filter((i) => !i.needs || can(i.needs));

// Personal account pages load without a workspace, so they offer a way back instead of its menu.
const nav = computed<NavGroup[]>(() => [
    ...(workspace.value ? [{ items: allowed(studio) }, { title: 'Manage', items: allowed(manage) }] : [{ items: [{ label: 'Back to workspace', href: '/dashboard' }] }]),
    { title: 'Your account', items: [...account, ...(user.value?.is_super_admin ? [{ label: 'Platform admin', href: '/admin' }] : [])] },
].filter((g) => g.items.length > 0));

const switchTo = (event: Event): void => router.post(`/workspaces/${(event.target as HTMLSelectElement).value}/switch`);
</script>

<template>
    <ShellLayout :title="title" :text="text" :nav="nav">
        <template v-if="workspace" #switcher>
            <label class="sr-only" for="workspace">Workspace</label>
            <select v-if="workspaces.length > 1" id="workspace" class="control" :value="workspace.id" @change="switchTo"><option v-for="w in workspaces" :key="w.id" :value="w.id">{{ w.name }}</option></select>
            <p v-else class="font-medium">{{ workspace.name }}</p>
            <p class="mt-1 text-muted tabular-nums">{{ workspace.plan }}, {{ formatNumber(workspace.credits) }} credits</p>
        </template>
        <template #notice>
            <p v-if="workspace && !workspace.usable" class="panel mb-6 border-warn px-4 py-3">
                <strong class="text-warn">Your plan is not active.</strong> You can still see everything here, but new videos and publishing are paused.
                <Link v-if="can('billing.manage')" href="/billing" class="link">Go to billing</Link>
            </p>
        </template>
        <template #actions><slot name="actions" /></template>
        <slot />
    </ShellLayout>
</template>
