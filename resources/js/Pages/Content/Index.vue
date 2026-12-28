<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import EmptyState from '@/Components/EmptyState.vue';
import ModalDialog from '@/Components/ModalDialog.vue';
import PaginationNav from '@/Components/PaginationNav.vue';
import SectionPanel from '@/Components/SectionPanel.vue';
import SelectField from '@/Components/SelectField.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import TextField from '@/Components/TextField.vue';
import VideoForm from '@/Components/VideoForm.vue';
import { label } from '@/Composables/format';
import { useWorkspace } from '@/Composables/useWorkspace';
import AppLayout from '@/Layouts/AppLayout.vue';
import type { Option, Paginated, TitledOption, VideoFormat } from '@/Types';

interface Topic { id: string; title: string; angle: string | null; format: VideoFormat; score: number | null; status: string; scheduled_for: string | null; channel: string | null; channel_id: string; niche: string | null }
const props = defineProps<{ topics: Paginated<Topic>; filters: { status?: string | null; search?: string | null }; channels: TitledOption[]; niches: Option[] }>();
const { can } = useWorkspace();
const filter = reactive({ search: props.filters.search ?? '', status: props.filters.status ?? '' });
const apply = (): void => router.get('/content', Object.fromEntries(Object.entries(filter).filter(([, v]) => v)), { preserveState: true, replace: true });
const dialog = ref<'add' | 'discover' | null>(null);
const making = ref<Topic | null>(null);
const form = useForm({ channel_id: props.channels[0]?.id ?? '', niche_id: null as string | null, title: '', angle: '', format: 'short' as VideoFormat, scheduled_for: '' });
const submit = (): void => {
    const done = { onSuccess: () => { dialog.value = null; form.reset(); } };
    if (dialog.value === 'discover') form.transform(({ channel_id, niche_id, format }) => ({ channel_id, niche_id, format })).post('/content/discover', done);
    else form.transform((d) => ({ ...d, scheduled_for: d.scheduled_for || null })).post('/content/topics', done);
};
const update = (topic: Topic, data: { status?: string; scheduled_for?: string | null }): void => router.patch(`/content/topics/${topic.id}`, data, { preserveScroll: true });
</script>

<template>
    <AppLayout title="Content studio" text="Ideas waiting to become videos. Those with a date come first, as your calendar.">
        <template v-if="can('content.edit') && channels.length" #actions><AppButton variant="secondary" @click="dialog = 'add'">Add topic</AppButton><AppButton @click="dialog = 'discover'">Find topics</AppButton></template>
        <form class="flex flex-wrap gap-3" role="search" @submit.prevent="apply">
            <input v-model="filter.search" type="search" class="control max-w-xs" placeholder="Search topics" aria-label="Search topics">
            <select v-model="filter.status" class="control w-44" aria-label="Status" @change="apply"><option value="">All statuses</option><option v-for="s in ['suggested', 'approved', 'used', 'rejected']" :key="s" :value="s">{{ label(s) }}</option></select>
            <AppButton type="submit" variant="secondary">Search</AppButton>
        </form>
        <SectionPanel title="Topics" flush>
            <table v-if="topics.data.length" class="data-table">
                <thead><tr><th>Topic</th><th>Channel</th><th>Status</th><th>Date</th><th><span class="sr-only">Actions</span></th></tr></thead>
                <tbody><tr v-for="t in topics.data" :key="t.id">
                    <td class="min-w-64"><span class="font-medium">{{ t.title }}</span><span v-if="t.angle" class="block text-muted">{{ t.angle }}</span><span class="block text-muted">{{ label(t.format) }}<template v-if="t.niche">, {{ t.niche }}</template><template v-if="t.score">, score {{ t.score }}</template></span></td>
                    <td>{{ t.channel }}</td><td><StatusBadge :status="t.status" /></td>
                    <td><input v-if="can('content.edit') && t.status !== 'used'" type="date" class="control w-40" :aria-label="`Date for ${t.title}`" :value="t.scheduled_for ?? ''" @change="update(t, { scheduled_for: ($event.target as HTMLInputElement).value || null })"><span v-else>{{ t.scheduled_for ?? '–' }}</span></td>
                    <td><div v-if="can('content.edit') && t.status !== 'used'" class="flex justify-end gap-4"><button type="button" class="link" @click="making = t">Make video</button><button v-if="t.status !== 'approved'" type="button" class="link" @click="update(t, { status: 'approved' })">Approve</button><button v-if="t.status !== 'rejected'" type="button" class="link" @click="update(t, { status: 'rejected' })">Reject</button></div></td>
                </tr></tbody>
            </table>
            <EmptyState v-else title="No topics here" :text="channels.length ? 'Find topics with AI, or add your own.' : 'Connect a channel first. Topics belong to a channel.'"><AppButton v-if="!channels.length" href="/channels">Go to channels</AppButton></EmptyState>
            <PaginationNav :page="topics" />
        </SectionPanel>
        <ModalDialog :model-value="dialog !== null" :title="dialog === 'discover' ? 'Find topics' : 'Add topic'" @update:model-value="dialog = null">
            <form class="space-y-4" @submit.prevent="submit">
                <p v-if="dialog === 'discover'" class="text-muted">AI searches the web for eight ideas. This uses credits.</p>
                <SelectField v-model="form.channel_id" label="Channel" :options="channels.map((c) => ({ value: c.id, label: c.title }))" :error="form.errors.channel_id" />
                <SelectField v-model="form.niche_id" label="Niche" :options="[{ value: null, label: 'None' }, ...niches.map((n) => ({ value: n.id, label: n.name }))]" :error="form.errors.niche_id" />
                <SelectField v-model="form.format" label="Format" :options="[{ value: 'short', label: 'Short' }, { value: 'long', label: 'Long video' }]" :error="form.errors.format" />
                <template v-if="dialog === 'add'">
                    <TextField v-model="form.title" label="Topic" required :maxlength="200" :error="form.errors.title" />
                    <TextField v-model="form.angle" label="Angle" :rows="3" hint="What makes your take different?" :maxlength="1000" :error="form.errors.angle" />
                    <TextField v-model="form.scheduled_for" label="Date" type="date" :error="form.errors.scheduled_for" />
                </template>
                <AppButton type="submit" :busy="form.processing">{{ dialog === 'discover' ? 'Find topics' : 'Add topic' }}</AppButton>
            </form>
        </ModalDialog>
        <ModalDialog :model-value="making !== null" title="Make a video" @update:model-value="making = null"><VideoForm v-if="making" :channels="channels" :niches="niches" :topic="making" /></ModalDialog>
    </AppLayout>
</template>
