<script setup lang="ts" generic="T">
import { Link } from '@inertiajs/vue3';
import type { Paginated } from '@/Types';

defineProps<{ page: Paginated<T> }>();
</script>

<template>
    <nav v-if="page.last_page > 1" class="flex items-center justify-between gap-4 border-t border-line px-4 py-3" aria-label="Pages">
        <Link v-if="page.prev_page_url" :href="page.prev_page_url" class="link">Previous</Link><span v-else class="text-muted">Previous</span>
        <span class="text-muted">Page {{ page.current_page }} of {{ page.last_page }}</span>
        <Link v-if="page.next_page_url" :href="page.next_page_url" class="link">Next</Link><span v-else class="text-muted">Next</span>
    </nav>
</template>
