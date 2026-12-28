<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import TextField from '@/Components/TextField.vue';
import AuthLayout from '@/Layouts/AuthLayout.vue';

const form = useForm({ password: '' });
</script>

<template>
    <AuthLayout title="Confirm it's you" text="Enter your password to open this page.">
        <form class="space-y-4" @submit.prevent="form.post('/user/confirm-password', { onFinish: () => form.reset() })">
            <TextField v-model="form.password" label="Password" type="password" autocomplete="current-password" required :error="form.errors.password" />
            <AppButton type="submit" class="w-full" :busy="form.processing">Continue</AppButton>
        </form>
    </AuthLayout>
</template>
