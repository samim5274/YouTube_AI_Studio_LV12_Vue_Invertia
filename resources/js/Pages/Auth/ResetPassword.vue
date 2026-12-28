<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import TextField from '@/Components/TextField.vue';
import AuthLayout from '@/Layouts/AuthLayout.vue';

const props = defineProps<{ token: string; email: string }>();
const form = useForm({ token: props.token, email: props.email, password: '', password_confirmation: '' });
</script>

<template>
    <AuthLayout title="Choose a new password" text="This logs you out everywhere else.">
        <form class="space-y-4" @submit.prevent="form.post('/reset-password')">
            <TextField v-model="form.email" label="Email" type="email" autocomplete="username" required :error="form.errors.email" />
            <TextField v-model="form.password" label="New password" type="password" autocomplete="new-password" required :error="form.errors.password" />
            <TextField v-model="form.password_confirmation" label="Repeat new password" type="password" autocomplete="new-password" required />
            <AppButton type="submit" class="w-full" :busy="form.processing">Save password</AppButton>
        </form>
    </AuthLayout>
</template>
