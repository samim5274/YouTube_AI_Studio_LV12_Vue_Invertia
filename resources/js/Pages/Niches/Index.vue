<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import CheckField from '@/Components/CheckField.vue';
import EmptyState from '@/Components/EmptyState.vue';
import ModalDialog from '@/Components/ModalDialog.vue';
import SectionPanel from '@/Components/SectionPanel.vue';
import TextField from '@/Components/TextField.vue';
import AppLayout from '@/Layouts/AppLayout.vue';

interface Niche { id: string; name: string; description: string | null; keywords: string[] | null; is_active: boolean }
defineProps<{ niches: Niche[] }>();
const open = ref(false);
const editing = ref<Niche | null>(null);
const form = useForm({ name: '', description: '', keywords: '', is_active: true });
const edit = (niche: Niche | null): void => {
    editing.value = niche;
    form.clearErrors();
    Object.assign(form, { name: niche?.name ?? '', description: niche?.description ?? '', keywords: (niche?.keywords ?? []).join(', '), is_active: niche?.is_active ?? true });
    open.value = true;
};
const save = (): void => {
    const request = form.transform((d) => ({ ...d, keywords: d.keywords.split(',').map((k) => k.trim()).filter(Boolean) }));
    const options = { preserveScroll: true, onSuccess: () => { open.value = false; } };
    if (editing.value) request.put(`/niches/${editing.value.id}`, options);
    else request.post('/niches', options);
};
</script>

<template>
    <AppLayout title="Niches" text="Subjects your channels cover. Automation rotates through the niches you assign to a channel.">
        <template #actions><AppButton @click="edit(null)">Add niche</AppButton></template>
        <SectionPanel title="Your niches" flush>
            <table v-if="niches.length" class="data-table">
                <thead><tr><th>Name</th><th>Keywords</th><th>In use</th><th><span class="sr-only">Actions</span></th></tr></thead>
                <tbody><tr v-for="n in niches" :key="n.id"><td>{{ n.name }}<span class="block text-muted">{{ n.description }}</span></td><td>{{ (n.keywords ?? []).join(', ') || '–' }}</td><td>{{ n.is_active ? 'Yes' : 'No' }}</td><td class="text-right"><button type="button" class="link" @click="edit(n)">Edit</button></td></tr></tbody>
            </table>
            <EmptyState v-else title="No niches yet" />
        </SectionPanel>
        <ModalDialog v-model="open" :title="editing ? 'Edit niche' : 'Add niche'">
            <form class="space-y-4" @submit.prevent="save">
                <TextField v-model="form.name" label="Name" required :maxlength="100" :error="form.errors.name" />
                <TextField v-model="form.description" label="Description" :rows="3" :maxlength="500" :error="form.errors.description" />
                <TextField v-model="form.keywords" label="Keywords" hint="Separate with commas." :error="form.errors.keywords" />
                <CheckField v-model="form.is_active" label="Use this niche" />
                <AppButton type="submit" :busy="form.processing">Save niche</AppButton>
            </form>
        </ModalDialog>
    </AppLayout>
</template>
