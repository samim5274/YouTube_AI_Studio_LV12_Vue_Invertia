<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import FlashMessages from '@/Components/FlashMessages.vue';
import { useTheme } from '@/Composables/useTheme';
import { useWorkspace } from '@/Composables/useWorkspace';

export interface NavGroup { title?: string; items: { label: string; href: string }[] }

defineProps<{ title: string; text?: string; nav: NavGroup[] }>();
const page = usePage();
const { user } = useWorkspace();
const { dark, toggle } = useTheme();
const menuOpen = ref(false);
const isCurrent = (href: string): boolean => {
    const path = page.url.split('?')[0] ?? '';
    return path === href || (href !== '/admin' && path.startsWith(`${href}/`));
};
</script>

<template>
    <Head :title="title" />
    <a href="#content" class="sr-only focus:not-sr-only focus:absolute focus:z-10 focus:bg-surface focus:p-3">Skip to content</a>
    <div class="min-h-dvh lg:grid lg:grid-cols-[15rem_minmax(0,1fr)]">
        <aside class="border-b border-line bg-surface lg:sticky lg:top-0 lg:flex lg:h-dvh lg:flex-col lg:overflow-y-auto lg:border-r lg:border-b-0">
            <div class="flex items-center justify-between gap-3 p-4">
                <Link href="/dashboard" class="font-semibold text-accent">AI YouTube Studio</Link>
                <button type="button" class="min-h-10 rounded-md border border-line px-3 lg:hidden" :aria-expanded="menuOpen" aria-controls="menu" @click="menuOpen = !menuOpen">Menu</button>
            </div>
            <div id="menu" class="flex-1 flex-col lg:flex" :class="menuOpen ? 'flex' : 'hidden'">
                <div class="px-4"><slot name="switcher" /></div>
                <nav class="flex-1 px-2 py-4" aria-label="Main">
                    <div v-for="(group, i) in nav" :key="i" class="mb-4">
                        <p v-if="group.title" class="px-3 pb-1 text-muted">{{ group.title }}</p>
                        <Link
                            v-for="item in group.items" :key="item.href" :href="item.href" class="block rounded-md px-3 py-2 hover:bg-sunken"
                            :class="isCurrent(item.href) ? 'bg-sunken font-semibold' : ''" :aria-current="isCurrent(item.href) ? 'page' : undefined"
                        >{{ item.label }}</Link>
                    </div>
                </nav>
                <div class="border-t border-line p-4">
                    <p class="truncate font-medium">{{ user?.name }}</p>
                    <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1">
                        <button type="button" class="link" @click="toggle">{{ dark ? 'Light mode' : 'Dark mode' }}</button>
                        <button type="button" class="link" @click="router.post('/logout')">Log out</button>
                    </div>
                </div>
            </div>
        </aside>
        <main id="content" class="min-w-0 px-4 py-6 sm:px-8 sm:py-8">
            <div class="mx-auto max-w-6xl">
                <slot name="notice" />
                <FlashMessages />
                <header class="mb-6 flex flex-wrap items-start justify-between gap-4">
                    <div class="min-w-0"><h1 class="text-2xl break-words">{{ title }}</h1><p v-if="text" class="max-w-prose text-muted">{{ text }}</p></div>
                    <div v-if="$slots.actions" class="flex flex-wrap gap-3"><slot name="actions" /></div>
                </header>
                <div class="space-y-6"><slot /></div>
            </div>
        </main>
    </div>
</template>
