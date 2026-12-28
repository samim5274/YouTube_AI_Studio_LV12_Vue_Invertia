<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import FlashMessages from '@/Components/FlashMessages.vue';
import IntervalToggle from '@/Components/IntervalToggle.vue';
import PlanCard from '@/Components/PlanCard.vue';
import TextField from '@/Components/TextField.vue';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import type { Interval, Plan } from '@/Types';

defineProps<{ workspaceName: string | null; plans: Plan[] }>();
const form = useForm({ name: '' });
const interval = ref<Interval>('monthly');
const busy = ref<string | null>(null);
const choose = (plan: Plan): void =>
    router.post('/onboarding/plan', { plan: plan.code, interval: interval.value }, { onStart: () => (busy.value = plan.code), onFinish: () => (busy.value = null) });
</script>

<template>
    <AuthLayout v-if="!workspaceName" title="Name your workspace" text="A workspace holds your channels, videos, team and billing. You can rename it later.">
        <FlashMessages />
        <form class="space-y-4" @submit.prevent="form.post('/onboarding/workspace')">
            <TextField v-model="form.name" label="Workspace name" required :maxlength="80" :error="form.errors.name" />
            <AppButton type="submit" :busy="form.processing">Continue</AppButton>
        </form>
    </AuthLayout>
    <AuthLayout v-else wide title="Choose a plan" :text="`For ${workspaceName}. You can change it at any time.`">
        <FlashMessages />
        <IntervalToggle v-model="interval" />
        <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <PlanCard v-for="plan in plans" :key="plan.id" :plan="plan" :interval="interval">
                <AppButton class="w-full" :busy="busy === plan.code" @click="choose(plan)">{{ plan.trial_days > 0 ? `Try free for ${plan.trial_days} days` : `Choose ${plan.name}` }}</AppButton>
            </PlanCard>
        </div>
        <p class="mt-4 text-muted">Each account gets one free trial. A second workspace starts when its first invoice is paid.</p>
    </AuthLayout>
</template>
