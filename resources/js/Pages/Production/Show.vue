<script setup lang="ts">
import { router, useForm, usePoll } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import ConfirmAction from '@/Components/ConfirmAction.vue';
import PublicationActions from '@/Components/PublicationActions.vue';
import SectionPanel from '@/Components/SectionPanel.vue';
import StageStrip from '@/Components/StageStrip.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import TextField from '@/Components/TextField.vue';
import { formatDateTime, label, toIso } from '@/Composables/format';
import { useWorkspace } from '@/Composables/useWorkspace';
import AppLayout from '@/Layouts/AppLayout.vue';
import type { ProjectRow, Publication, StageName } from '@/Types';

interface Scene { narration: string; visual_prompt: string }
interface MediaFile { id: string; url: string; mime: string }
const props = defineProps<{
    project: ProjectRow & { niche: string | null; auto_publish: boolean; language: string; scheduled_publish_at: string | null };
    script: { version: number; title: string; scenes: Scene[]; claims: { claim: string; source_url: string }[] } | null;
    versions: { version: number; title: string; origin: string; at: string | null }[];
    sources: { url: string; title: string | null; is_valid: boolean; validation_note: string | null }[];
    metadata: { title: string; description: string; tags: string[] | null; category_id: string; contains_synthetic_media: boolean } | null;
    publication: Publication | null; video: MediaFile | null; thumbnail: MediaFile | null;
    checks: { name: string; result: string; problems: string[]; note: string | null }[];
    logs: { id: number; stage: string | null; level: string; message: string; created_at: string }[];
}>();
const { can } = useWorkspace();
const working = computed(() => props.project.status === 'processing');
const editable = computed(() => can('content.edit') && !working.value);
const poll = usePoll(4000, {}, { autoStart: working.value });
watch(working, (busy) => (busy ? poll.start() : poll.stop()));

const base = `/projects/${props.project.id}`;
const action = useForm({});
const from = ref<StageName>('script');
const restart = (): void => router.post(`${base}/start`, { from: from.value }, { preserveScroll: true });
const publishForm = useForm({ publish_at: '' });
const publish = (): void => { publishForm.transform((d) => ({ publish_at: toIso(d.publish_at) })).post(`${base}/publish`, { preserveScroll: true }); };

const scriptForm = useForm({ title: '', scenes: [] as Scene[] });
const editingScript = ref(false);
const editScript = (): void => { scriptForm.title = props.script?.title ?? ''; scriptForm.scenes = (props.script?.scenes ?? []).map((s) => ({ narration: s.narration, visual_prompt: s.visual_prompt })); editingScript.value = true; };
const saveScript = (): void => scriptForm.post(`${base}/script`, { preserveScroll: true, onSuccess: () => { editingScript.value = false; from.value = 'voice'; } });

const detailsForm = useForm({ title: '', description: '', tags: '' });
const editingDetails = ref(false);
const editDetails = (): void => { Object.assign(detailsForm, { title: props.metadata?.title ?? '', description: props.metadata?.description ?? '', tags: (props.metadata?.tags ?? []).join(', ') }); editingDetails.value = true; };
const saveDetails = (): void => { detailsForm.transform((d) => ({ ...d, tags: d.tags.split(',').map((t) => t.trim()).filter(Boolean) })).put(`${base}/metadata`, { preserveScroll: true, onSuccess: () => { editingDetails.value = false; } }); };
const sceneError = (i: number, field: keyof Scene): string | undefined => (scriptForm.errors as Record<string, string | undefined>)[`scenes.${i}.${field}`];
</script>

<template>
    <AppLayout :title="project.title" :text="[label(project.format), project.channel, project.niche].filter(Boolean).join(', ')">
        <template v-if="can('content.edit')" #actions>
            <AppButton v-if="project.status === 'failed'" :busy="action.processing" @click="action.post(`${base}/retry`)">Try again</AppButton>
            <ConfirmAction v-if="working" :url="`${base}/cancel`" label="Cancel production" title="Cancel this video?" text="Work stops at the next safe point. Credits for finished steps are not returned." />
            <ConfirmAction v-else :url="base" method="delete" label="Delete" title="Delete this video?" text="Its files are deleted from this workspace. A copy already on YouTube stays there." />
        </template>

        <SectionPanel title="Progress">
            <template #actions><StatusBadge :status="project.status" /></template>
            <StageStrip :stages="project.stages" detailed />
            <p v-if="project.failure" class="mt-4 text-bad">{{ project.failure }}</p>
            <form v-if="editable && project.status !== 'published'" class="mt-5 flex flex-wrap items-end gap-3" @submit.prevent="restart">
                <label>Make again from<select v-model="from" class="control mt-1 w-48"><option v-for="s in (['research', 'script', 'voice', 'visuals', 'render', 'thumbnail', 'metadata', 'quality'] as const)" :key="s" :value="s">{{ label(s) }}</option></select></label>
                <AppButton type="submit" variant="secondary">Start</AppButton><span class="pb-2 text-muted">Uses credits again for the steps it repeats.</span>
            </form>
        </SectionPanel>

        <div class="grid items-start gap-6 lg:grid-cols-2">
            <SectionPanel title="Preview">
                <video v-if="video" :key="video.id" controls preload="metadata" class="max-h-[32rem] w-full rounded-md bg-black" :poster="thumbnail?.url"><source :src="video.url" :type="video.mime"></video>
                <img v-else-if="thumbnail" :src="thumbnail.url" alt="Thumbnail" class="rounded-md"><p v-else class="text-muted">The video appears here once it has been rendered.</p>
            </SectionPanel>
            <SectionPanel title="Publishing">
                <template v-if="publication">
                    <p><StatusBadge :status="publication.status" /></p>
                    <p v-if="publication.youtube_url" class="mt-2"><a :href="publication.youtube_url" target="_blank" rel="noopener" class="link">Open on YouTube</a></p>
                    <p v-if="publication.publish_at" class="mt-2 text-muted">Goes public {{ formatDateTime(publication.publish_at) }}</p><p v-if="publication.error" class="mt-2 text-bad">{{ publication.error }}</p>
                    <PublicationActions v-if="can('content.publish')" :publication="publication" />
                </template>
                <form v-if="project.status === 'ready' && can('content.publish')" class="mt-2 space-y-4" @submit.prevent="publish">
                    <TextField v-model="publishForm.publish_at" label="Publish at" type="datetime-local" hint="Leave empty to publish now. Every safety check runs again first." :error="publishForm.errors.publish_at" />
                    <AppButton type="submit" :busy="publishForm.processing">Publish to YouTube</AppButton>
                </form>
                <p v-else-if="!publication" class="text-muted">{{ project.auto_publish ? 'Publishes automatically once every check passes.' : 'You can publish once every check passes.' }}</p>
            </SectionPanel>
        </div>

        <SectionPanel v-if="checks.length" title="Safety checks" text="These reduce risk but are not legal advice, and they do not prove that a video is free of copyright claims.">
            <ul class="grid gap-3 sm:grid-cols-2"><li v-for="c in checks" :key="c.name"><StatusBadge :status="c.result" /> <span class="font-medium">{{ label(c.name) }}</span><ul v-if="c.problems.length" class="list-disc pl-5 text-muted"><li v-for="p in c.problems" :key="p">{{ p }}</li></ul><p v-else-if="c.note" class="text-muted">{{ c.note }}</p></li></ul>
        </SectionPanel>

        <SectionPanel v-if="metadata" title="Video details">
            <template v-if="editable && !publication?.youtube_video_id" #actions><AppButton v-if="!editingDetails" variant="secondary" @click="editDetails">Edit</AppButton></template>
            <form v-if="editingDetails" class="space-y-4" @submit.prevent="saveDetails">
                <TextField v-model="detailsForm.title" label="Title" required :maxlength="100" :error="detailsForm.errors.title" />
                <TextField v-model="detailsForm.description" label="Description" :rows="8" required :maxlength="5000" :error="detailsForm.errors.description" />
                <TextField v-model="detailsForm.tags" label="Tags" hint="Separate with commas." :error="detailsForm.errors.tags" />
                <div class="flex gap-3"><AppButton type="submit" :busy="detailsForm.processing">Save details</AppButton><AppButton variant="secondary" @click="editingDetails = false">Discard</AppButton></div>
            </form>
            <template v-else><p class="font-semibold">{{ metadata.title }}</p><p class="mt-2 max-w-prose whitespace-pre-line">{{ metadata.description }}</p><p class="mt-2 text-muted">{{ (metadata.tags ?? []).join(', ') }}</p><p v-if="metadata.contains_synthetic_media" class="mt-2 text-muted">Declared to YouTube as altered or synthetic content.</p></template>
        </SectionPanel>

        <SectionPanel v-if="script" :title="`Script, version ${script.version}`">
            <template v-if="editable" #actions><AppButton v-if="!editingScript" variant="secondary" @click="editScript">Edit</AppButton></template>
            <form v-if="editingScript" class="space-y-5" @submit.prevent="saveScript">
                <TextField v-model="scriptForm.title" label="Title" required :error="scriptForm.errors.title" />
                <fieldset v-for="(scene, i) in scriptForm.scenes" :key="i" class="space-y-3 border-t border-line pt-4"><legend class="font-semibold">Scene {{ i + 1 }}</legend>
                    <TextField v-model="scene.narration" label="Narration" :rows="3" required :error="sceneError(i, 'narration')" /><TextField v-model="scene.visual_prompt" label="Visual" :rows="2" required :error="sceneError(i, 'visual_prompt')" />
                    <button v-if="scriptForm.scenes.length > 2" type="button" class="link" @click="scriptForm.scenes.splice(i, 1)">Remove scene</button></fieldset>
                <div class="flex flex-wrap gap-3"><AppButton variant="secondary" @click="scriptForm.scenes.push({ narration: '', visual_prompt: '' })">Add scene</AppButton><AppButton type="submit" :busy="scriptForm.processing">Save as new version</AppButton><AppButton variant="secondary" @click="editingScript = false">Discard</AppButton></div>
            </form>
            <ol v-else class="list-decimal space-y-3 pl-5"><li v-for="(scene, i) in script.scenes" :key="i" class="max-w-prose">{{ scene.narration }}<span class="block text-muted">{{ scene.visual_prompt }}</span></li></ol>
            <details v-if="versions.length > 1" class="mt-4"><summary class="cursor-pointer text-muted">All versions</summary><ul class="mt-2"><li v-for="v in versions" :key="v.version">Version {{ v.version }}, {{ label(v.origin).toLowerCase() }}, {{ formatDateTime(v.at) }}</li></ul></details>
        </SectionPanel>

        <SectionPanel v-if="sources.length" title="Sources"><ul class="space-y-2"><li v-for="s in sources" :key="s.url"><StatusBadge :status="s.is_valid ? 'passed' : 'failed'" /> <a :href="s.url" target="_blank" rel="noopener nofollow" class="link break-all">{{ s.title || s.url }}</a><span v-if="s.validation_note" class="text-muted"> {{ s.validation_note }}</span></li></ul></SectionPanel>
        <SectionPanel v-if="logs.length" title="Activity"><ul class="space-y-1"><li v-for="l in logs" :key="l.id"><span class="text-muted tabular-nums">{{ formatDateTime(l.created_at) }}</span> <span :class="l.level === 'error' ? 'text-bad' : ''">{{ l.message }}</span></li></ul></SectionPanel>
    </AppLayout>
</template>
