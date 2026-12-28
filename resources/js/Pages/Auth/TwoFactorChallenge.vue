<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import TextField from '@/Components/TextField.vue';
import AuthLayout from '@/Layouts/AuthLayout.vue';

const useRecovery = ref(false);
const form = useForm({ code: '', recovery_code: '' });
const toggle = (): void => { useRecovery.value = !useRecovery.value; form.reset(); form.clearErrors(); };
</script>

<template>
    <AuthLayout title="Two-step login" :text="useRecovery ? 'Enter one of your recovery codes.' : 'Enter the code from your authenticator app.'">
        <form class="space-y-4" @submit.prevent="form.post('/two-factor-challenge')">
            <TextField v-if="useRecovery" v-model="form.recovery_code" label="Recovery code" autocomplete="one-time-code" required :error="form.errors.recovery_code" />
            <TextField v-else v-model="form.code" label="Code" autocomplete="one-time-code" required :maxlength="6" :error="form.errors.code" />
            <AppButton type="submit" class="w-full" :busy="form.processing">Log in</AppButton>
        </form>
        <button type="button" class="link mt-6" @click="toggle">{{ useRecovery ? 'Use the app code' : 'Use a recovery code' }}</button>
    </AuthLayout>
</template>
