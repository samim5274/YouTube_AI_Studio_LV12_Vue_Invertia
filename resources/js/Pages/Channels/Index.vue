<script setup lang="ts">
import { computed } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import EmptyState from '@/Components/EmptyState.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { useWorkspace } from '@/Composables/useWorkspace';
import AppLayout from '@/Layouts/AppLayout.vue';
import type { Channel } from '@/Types';

const props = defineProps<{ channels: (Channel & { automation_enabled: boolean })[]; limit: number; configured: boolean }>();
const { can } = useWorkspace();
const mayConnect = computed(() => can('channels.manage') && props.configured);
</script>

<template>
    <AppLayout title="Channels" :text="`Your plan includes ${limit} connected ${limit === 1 ? 'channel' : 'channels'}.`">
        <template v-if="mayConnect" #actions><AppButton href="/channels/connect">Connect a channel</AppButton></template>
        <p v-if="!configured" class="panel border-warn px-4 py-3"><strong class="text-warn">YouTube is not set up yet.</strong> The platform operator must add Google sign-in details before channels can be connected.</p>
        <ul v-if="channels.length" class="grid gap-4 md:grid-cols-2">
            <li v-for="c in channels" :key="c.id" class="panel flex items-center gap-4 p-4">
                <img v-if="c.thumbnail_url" :src="c.thumbnail_url" alt="" width="48" height="48" class="size-12 rounded-full" referrerpolicy="no-referrer">
                <span v-else class="grid size-12 shrink-0 place-items-center rounded-full bg-sunken font-semibold" aria-hidden="true">{{ c.title.charAt(0) }}</span>
                <div class="min-w-0 flex-1"><p class="truncate font-semibold">{{ c.title }}</p><StatusBadge :status="c.status" /><p class="text-muted">{{ c.last_error ?? (c.automation_enabled ? 'Automation on' : 'Automation off') }}</p></div>
                <AppButton v-if="can('channels.manage')" variant="secondary" :href="`/channels/${c.id}`">Settings</AppButton>
            </li>
        </ul>
        <div v-else class="panel"><EmptyState title="No channels yet" text="Connect a YouTube channel to start making videos for it."><AppButton v-if="mayConnect" href="/channels/connect">Connect a channel</AppButton></EmptyState></div>
    </AppLayout>
</template>
