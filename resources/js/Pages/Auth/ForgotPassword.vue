<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import TextField from '@/Components/TextField.vue';
import AuthLayout from '@/Layouts/AuthLayout.vue';

defineProps<{ status?: string | null }>();
const form = useForm({ email: '' });
</script>

<template>
    <AuthLayout title="Reset your password" text="We will email you a link to choose a new one." :status="status">
        <form class="space-y-4" @submit.prevent="form.post('/forgot-password')">
            <TextField v-model="form.email" label="Email" type="email" autocomplete="username" required :error="form.errors.email" />
            <AppButton type="submit" class="w-full" :busy="form.processing">Send link</AppButton>
        </form>
        <p class="mt-6"><Link href="/login" class="link">Back to log in</Link></p>
    </AuthLayout>
</template>
