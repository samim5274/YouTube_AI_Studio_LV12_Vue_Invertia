<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import AppButton from './AppButton.vue';
import TextField from './TextField.vue';
import type { Publication } from '@/Types';

/** After an unclear upload, a person must check YouTube so the video is never published twice. */
const props = defineProps<{ publication: Publication }>();
const form = useForm({ youtube_video_id: '', confirmed_missing: false });
const send = (missing: boolean): void => { form.transform((d) => ({ youtube_video_id: missing ? null : d.youtube_video_id, confirmed_missing: missing })).post(`/publications/${props.publication.id}/reconcile`, { preserveScroll: true }); };
</script>

<template>
    <form v-if="publication.status === 'needs_reconciliation'" class="mt-4 space-y-3 border-t border-line pt-4" @submit.prevent="send(false)">
        <p>The connection dropped during the upload, so we cannot tell whether YouTube received this video. Check YouTube Studio, then choose one.</p>
        <TextField v-model="form.youtube_video_id" label="It is there. Its video ID is" placeholder="dQw4w9WgXcQ" required :maxlength="11" :error="form.errors.youtube_video_id" />
        <div class="flex flex-wrap gap-3"><AppButton type="submit" :busy="form.processing">Link this video</AppButton><AppButton variant="secondary" :busy="form.processing" @click="send(true)">It is not there, upload again</AppButton></div>
    </form>
</template>
