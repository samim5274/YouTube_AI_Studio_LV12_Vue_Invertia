<script setup lang="ts">
import { useWorkspace } from '@/Composables/useWorkspace';

const { flash } = useWorkspace();
</script>

<template>
    <div aria-live="polite">
        <p v-if="flash.success" class="panel mb-6 border-ok px-4 py-3"><strong class="text-ok">Done.</strong> {{ flash.success }}</p>
        <p v-if="flash.error" class="panel mb-6 border-bad px-4 py-3" role="alert"><strong class="text-bad">Not done.</strong> {{ flash.error }}</p>
    </div>
</template>
