<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import CheckField from '@/Components/CheckField.vue';
import EmptyState from '@/Components/EmptyState.vue';
import SectionPanel from '@/Components/SectionPanel.vue';
import SelectField from '@/Components/SelectField.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import TextField from '@/Components/TextField.vue';
import { formatDate, label, timezones } from '@/Composables/format';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps<{
    settings: { enabled: boolean; daily_video_target: number; long_form_target: number; shorts_target: number; daily_credit_budget: number | null; auto_publish: boolean; timezone: string; paused_reason: string | null };
    dailyLimit: number; runs: { id: string; date: string; slot: string; status: string; note: string | null; channel: string | null; project_id: string | null; title: string | null }[];
}>();
const { paused_reason: _paused, daily_video_target: _total, ...initial } = props.settings;
const form = useForm(initial);
const total = computed(() => Number(form.long_form_target) + Number(form.shorts_target));
const errors = computed(() => form.errors as Record<string, string | undefined>);
const save = (): void => { form.transform((d) => ({ ...d, daily_credit_budget: d.daily_credit_budget || null, daily_video_target: total.value })).put('/automation', { preserveScroll: true }); };
</script>

<template>
    <AppLayout title="Automation" text="Plans, makes and publishes videos every day for the channels you include.">
        <p v-if="settings.paused_reason" class="panel border-warn px-4 py-3"><strong class="text-warn">Paused:</strong> {{ label(settings.paused_reason).toLowerCase() }}</p>
        <SectionPanel title="Daily plan">
            <form class="space-y-5" @submit.prevent="save">
                <CheckField v-model="form.enabled" label="Make videos every day" />
                <div class="grid gap-4 sm:grid-cols-2">
                    <TextField v-model.number="form.long_form_target" label="Long videos a day" type="number" :min="0" :max="100" :error="errors.long_form_target" /><TextField v-model.number="form.shorts_target" label="Shorts a day" type="number" :min="0" :max="100" :error="errors.shorts_target" />
                    <TextField v-model.number="form.daily_credit_budget" label="Daily credit limit" type="number" :min="1" hint="Leave empty for no limit beyond your balance." :error="errors.daily_credit_budget" /><SelectField v-model="form.timezone" label="Time zone" :options="timezones().map((z) => ({ value: z, label: z }))" :error="errors.timezone" />
                </div>
                <p :class="total > dailyLimit ? 'text-bad' : 'text-muted'">{{ total }} videos a day. Your plan allows {{ dailyLimit }}.<template v-if="errors.daily_video_target"> {{ errors.daily_video_target }}</template></p>
                <CheckField v-model="form.auto_publish" label="Publish automatically" hint="Only videos that pass every safety check are published. The rest wait for you." />
                <AppButton type="submit" :busy="form.processing" :disabled="total > dailyLimit">Save plan</AppButton>
            </form>
        </SectionPanel>
        <SectionPanel title="Recent runs" flush>
            <table v-if="runs.length" class="data-table"><thead><tr><th>Date</th><th>Video</th><th>Channel</th><th>Result</th></tr></thead><tbody><tr v-for="r in runs" :key="r.id"><td class="whitespace-nowrap">{{ formatDate(r.date) }}</td><td><Link v-if="r.project_id && r.title" :href="`/projects/${r.project_id}`" class="link">{{ r.title }}</Link><span v-else>{{ label(r.slot) }}</span></td><td>{{ r.channel ?? '–' }}</td><td><StatusBadge :status="r.status" /><span v-if="r.note" class="block max-w-xs text-muted">{{ r.note }}</span></td></tr></tbody></table>
            <EmptyState v-else title="No runs yet" text="Turn automation on and include at least one channel." />
        </SectionPanel>
    </AppLayout>
</template>
