<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import SectionPanel from '@/Components/SectionPanel.vue';
import TextField from '@/Components/TextField.vue';
import { formatDate } from '@/Composables/format';
import { useWorkspace } from '@/Composables/useWorkspace';
import AppLayout from '@/Layouts/AppLayout.vue';

defineProps<{ deletionRequestedAt: string | null }>();
const { user } = useWorkspace();
const form = useForm({ name: user.value?.name ?? '', email: user.value?.email ?? '' });
const removal = useForm({ password: '' });
</script>

<template>
    <AppLayout title="Profile">
        <SectionPanel title="Your details"><form class="max-w-md space-y-4" @submit.prevent="form.put('/user/profile-information', { errorBag: 'updateProfileInformation', preserveScroll: true })"><TextField v-model="form.name" label="Name" autocomplete="name" required :error="form.errors.name" /><TextField v-model="form.email" label="Email" type="email" autocomplete="email" required hint="You will need to confirm a new address." :error="form.errors.email" /><AppButton type="submit" :busy="form.processing">Save details</AppButton><span v-if="form.recentlySuccessful" class="ml-3 text-ok" role="status">Saved</span></form></SectionPanel>
        <SectionPanel title="Delete your account" text="We handle requests within 30 days. Invoices are kept as long as the law requires.">
            <div v-if="deletionRequestedAt"><p>You asked for this on {{ formatDate(deletionRequestedAt) }}.</p><AppButton variant="secondary" class="mt-3" @click="router.delete('/settings/deletion')">Keep my account</AppButton></div>
            <form v-else class="max-w-md space-y-4" @submit.prevent="removal.post('/settings/deletion', { onFinish: () => removal.reset() })"><TextField v-model="removal.password" label="Password" type="password" autocomplete="current-password" required :error="removal.errors.password" /><AppButton type="submit" variant="danger" :busy="removal.processing">Request deletion</AppButton></form>
        </SectionPanel>
    </AppLayout>
</template>
