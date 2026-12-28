<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import CheckField from '@/Components/CheckField.vue';
import TextField from '@/Components/TextField.vue';
import AuthLayout from '@/Layouts/AuthLayout.vue';

defineProps<{ status?: string | null }>();
const form = useForm({ email: '', password: '', remember: false });
const submit = (): void => form.post('/login', { onFinish: () => form.reset('password') });
</script>

<template>
    <AuthLayout title="Log in" :status="status">
        <form class="space-y-4" @submit.prevent="submit">
            <TextField v-model="form.email" label="Email" type="email" autocomplete="username" required :error="form.errors.email" />
            <TextField v-model="form.password" label="Password" type="password" autocomplete="current-password" required :error="form.errors.password" />
            <CheckField v-model="form.remember" label="Keep me logged in" />
            <AppButton type="submit" class="w-full" :busy="form.processing">Log in</AppButton>
        </form>
        <p class="mt-6 flex justify-between"><Link href="/register" class="link">Create an account</Link><Link href="/forgot-password" class="link">Forgot password?</Link></p>
    </AuthLayout>
</template>
