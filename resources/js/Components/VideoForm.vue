<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import AppButton from './AppButton.vue';
import CheckField from './CheckField.vue';
import SelectField from './SelectField.vue';
import TextField from './TextField.vue';
import { toIso } from '@/Composables/format';
import type { Option, TitledOption, VideoFormat } from '@/Types';

const props = defineProps<{ channels: TitledOption[]; niches: Option[]; topic?: { id: string; title: string; format: VideoFormat; channel_id: string } }>();
const form = useForm({
    channel_id: props.topic?.channel_id ?? props.channels[0]?.id ?? '', format: props.topic?.format ?? ('short' as VideoFormat), niche_id: null as string | null,
    topic_id: props.topic?.id ?? null, duration: null as number | null, auto_publish: true, publish_at: '',
});
const submit = (): void => { form.transform((data) => ({ ...data, duration: data.duration || null, publish_at: toIso(data.publish_at) })).post('/projects'); };
</script>

<template>
    <form class="space-y-4" @submit.prevent="submit">
        <p v-if="topic"><span class="text-muted">Topic:</span> {{ topic.title }}</p>
        <SelectField v-else v-model="form.channel_id" label="Channel" required :options="channels.map((c) => ({ value: c.id, label: c.title }))" :error="form.errors.channel_id" />
        <SelectField v-model="form.format" label="Format" :options="[{ value: 'short', label: 'Short (vertical)' }, { value: 'long', label: 'Long video (landscape)' }]" :error="form.errors.format" />
        <SelectField v-if="!topic" v-model="form.niche_id" label="Niche" :options="[{ value: null, label: 'Any niche of this channel' }, ...niches.map((n) => ({ value: n.id, label: n.name }))]" :error="form.errors.niche_id" />
        <TextField v-model.number="form.duration" label="Length in seconds" type="number" :min="15" hint="Leave empty for the usual length." :error="form.errors.duration" />
        <CheckField v-model="form.auto_publish" label="Publish when every check passes" hint="If a safety check fails, the video is held and nothing is published." />
        <TextField v-if="form.auto_publish" v-model="form.publish_at" label="Publish at" type="datetime-local" hint="Leave empty to publish as soon as it is ready." :error="form.errors.publish_at" />
        <AppButton type="submit" :busy="form.processing">Make video</AppButton>
    </form>
</template>
