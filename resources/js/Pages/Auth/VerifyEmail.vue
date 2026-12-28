<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import AuthLayout from '@/Layouts/AuthLayout.vue';

defineProps<{ status?: string | null }>();
const form = useForm({});
</script>

<template>
    <AuthLayout title="Check your email" text="Open the link we sent you to confirm your address." :status="status === 'verification-link-sent' ? 'We sent a new link.' : null">
        <div class="flex gap-3">
            <AppButton :busy="form.processing" @click="form.post('/email/verification-notification')">Send again</AppButton>
            <AppButton variant="secondary" @click="router.post('/logout')">Log out</AppButton>
        </div>
    </AuthLayout>
</template>
