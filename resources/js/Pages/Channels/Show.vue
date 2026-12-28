<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import CheckField from '@/Components/CheckField.vue';
import ConfirmAction from '@/Components/ConfirmAction.vue';
import SectionPanel from '@/Components/SectionPanel.vue';
import SelectField from '@/Components/SelectField.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import TextField from '@/Components/TextField.vue';
import { timezones } from '@/Composables/format';
import AppLayout from '@/Layouts/AppLayout.vue';
import type { Channel, Option, VideoFormat } from '@/Types';

interface Settings {
    language: string; timezone: string; privacy: string; category_id: string; made_for_kids: boolean; automation_enabled: boolean; visual_mode: string; visual_style: string | null; burn_subtitles: boolean; voice_profile_id: string | null;
}
interface Schedule { format: VideoFormat; day_of_week: number | null; time: string; is_active: boolean }
const props = defineProps<{ channel: Channel; settings: Settings | null; schedules: Schedule[]; nicheIds: string[]; niches: Option[]; voices: Option[] }>();
const defaults: Settings = { language: 'en', timezone: 'Asia/Dhaka', privacy: 'public', category_id: '27', made_for_kids: false, automation_enabled: false, visual_mode: 'image', visual_style: null, burn_subtitles: true, voice_profile_id: null };
const form = useForm({ ...(props.settings ?? defaults), niche_ids: [...props.nicheIds], schedules: props.schedules.map((s) => ({ ...s, time: s.time.slice(0, 5) })) });
const days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
const save = (): void => form.put(`/channels/${props.channel.id}`, { preserveScroll: true });
</script>

<template>
    <AppLayout :title="channel.title">
        <template #actions><AppButton v-if="channel.status !== 'connected'" href="/channels/connect">Reconnect</AppButton><ConfirmAction :url="`/channels/${channel.id}`" method="delete" label="Disconnect" title="Disconnect this channel?" text="Automation stops for this channel and we delete its YouTube access. Videos already on YouTube stay there." /></template>
        <p><StatusBadge :status="channel.status" /><span v-if="channel.last_error" class="ml-2 text-muted">{{ channel.last_error }}</span></p>
        <form class="space-y-6" @submit.prevent="save">
            <SectionPanel title="Videos">
                <div class="grid gap-4 sm:grid-cols-2">
                    <SelectField v-model="form.language" label="Language" :options="[{ value: 'en', label: 'English' }, { value: 'bn', label: 'বাংলা' }, { value: 'hi', label: 'हिन्दी' }, { value: 'es', label: 'Español' }, { value: 'ar', label: 'العربية' }]" :error="form.errors.language" />
                    <SelectField v-model="form.voice_profile_id" label="Voice" :options="[{ value: null, label: 'Workspace default' }, ...voices.map((v) => ({ value: v.id, label: v.name }))]" :error="form.errors.voice_profile_id" />
                    <SelectField v-model="form.visual_mode" label="Visuals" hint="Video clips cost far more credits than images." :options="[{ value: 'image', label: 'Images with motion' }, { value: 'video', label: 'Generated video clips' }]" :error="form.errors.visual_mode" />
                    <TextField v-model="form.visual_style" label="Visual style" placeholder="Soft watercolour, warm light" :maxlength="200" :error="form.errors.visual_style" />
                    <CheckField v-model="form.burn_subtitles" label="Show subtitles in the video" />
                </div>
            </SectionPanel>
            <SectionPanel title="Publishing">
                <div class="grid gap-4 sm:grid-cols-2">
                    <SelectField v-model="form.privacy" label="Visibility" :options="[{ value: 'public', label: 'Public' }, { value: 'unlisted', label: 'Unlisted' }, { value: 'private', label: 'Private' }]" :error="form.errors.privacy" />
                    <SelectField v-model="form.category_id" label="YouTube category" :options="[{ value: '27', label: 'Education' }, { value: '28', label: 'Science and technology' }, { value: '22', label: 'People and blogs' }, { value: '24', label: 'Entertainment' }, { value: '25', label: 'News and politics' }, { value: '26', label: 'How-to and style' }, { value: '17', label: 'Sports' }, { value: '19', label: 'Travel and events' }, { value: '20', label: 'Gaming' }]" :error="form.errors.category_id" />
                    <SelectField v-model="form.timezone" label="Time zone" :options="timezones().map((z) => ({ value: z, label: z }))" :error="form.errors.timezone" />
                    <CheckField v-model="form.made_for_kids" label="Made for children" hint="YouTube requires a truthful answer. It limits comments and personalised ads." />
                </div>
            </SectionPanel>
            <SectionPanel title="Automation">
                <CheckField v-model="form.automation_enabled" label="Include this channel in daily automation" />
                <fieldset class="mt-5"><legend class="font-medium">Niches</legend>
                    <p v-if="!niches.length" class="text-muted">Add a niche first.</p>
                    <div class="mt-2 flex flex-wrap gap-x-6 gap-y-2"><label v-for="n in niches" :key="n.id" class="flex items-center gap-2"><input v-model="form.niche_ids" type="checkbox" :value="n.id" class="size-4 accent-accent">{{ n.name }}</label></div>
                </fieldset>
                <fieldset class="mt-5"><legend class="font-medium">Publishing times</legend>
                    <p class="text-muted">In the channel's time zone. Without a time, videos publish as soon as they pass their checks.</p>
                    <ul class="mt-3 space-y-3">
                        <li v-for="(slot, i) in form.schedules" :key="i" class="flex flex-wrap items-center gap-3">
                            <select v-model="slot.format" class="control w-36" aria-label="Format"><option value="long">Long video</option><option value="short">Short</option></select>
                            <select v-model="slot.day_of_week" class="control w-40" aria-label="Day"><option :value="null">Every day</option><option v-for="(day, d) in days" :key="day" :value="d">{{ day }}</option></select>
                            <input v-model="slot.time" type="time" required class="control w-32" aria-label="Time">
                            <label class="flex items-center gap-2"><input v-model="slot.is_active" type="checkbox" class="size-4 accent-accent">On</label>
                            <button type="button" class="link" @click="form.schedules.splice(i, 1)">Remove</button>
                        </li>
                    </ul>
                    <AppButton variant="secondary" class="mt-3" @click="form.schedules.push({ format: 'short', day_of_week: null, time: '18:00', is_active: true })">Add a time</AppButton>
                </fieldset>
            </SectionPanel>
            <AppButton type="submit" :busy="form.processing">Save settings</AppButton>
        </form>
    </AppLayout>
</template>
