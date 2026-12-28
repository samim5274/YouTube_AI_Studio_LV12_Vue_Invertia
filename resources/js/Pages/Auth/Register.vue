<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import TextField from '@/Components/TextField.vue';
import AuthLayout from '@/Layouts/AuthLayout.vue';

const form = useForm({ name: '', email: '', password: '', password_confirmation: '' });
const submit = (): void => form.post('/register', { onFinish: () => form.reset('password', 'password_confirmation') });
</script>

<template>
    <AuthLayout title="Create your account">
        <form class="space-y-4" @submit.prevent="submit">
            <TextField v-model="form.name" label="Name" autocomplete="name" required :error="form.errors.name" />
            <TextField v-model="form.email" label="Email" type="email" autocomplete="username" required :error="form.errors.email" />
            <TextField v-model="form.password" label="Password" type="password" autocomplete="new-password" required :error="form.errors.password" />
            <TextField v-model="form.password_confirmation" label="Repeat password" type="password" autocomplete="new-password" required />
            <AppButton type="submit" class="w-full" :busy="form.processing">Create account</AppButton>
        </form>
        <p class="mt-6">Already have an account? <Link href="/login" class="link">Log in</Link></p>
    </AuthLayout>
</template>
