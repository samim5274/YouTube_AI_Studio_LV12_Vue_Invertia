<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import FlashMessages from '@/Components/FlashMessages.vue';
import { label } from '@/Composables/format';
import { useWorkspace } from '@/Composables/useWorkspace';
import AuthLayout from '@/Layouts/AuthLayout.vue';

const props = defineProps<{ token: string; workspace: string | null; email: string | null; role: string | null }>();
const { user } = useWorkspace();
const form = useForm({});
const accept = (): void => form.post(`/invitations/${props.token}/accept`);
</script>

<template>
    <AuthLayout v-if="!workspace" title="This invitation is no longer valid" text="Ask the person who invited you to send a new one."><Link href="/login" class="link">Go to log in</Link></AuthLayout>
    <AuthLayout v-else :title="`Join ${workspace}`" :text="`You are invited as ${label(role).toLowerCase()}, using ${email}.`">
        <FlashMessages />
        <AppButton v-if="user" :busy="form.processing" @click="accept">Accept invitation</AppButton>
        <p v-else><Link href="/login" class="link">Log in</Link> or <Link href="/register" class="link">create an account</Link> with that address, then open this link again.</p>
    </AuthLayout>
</template>
