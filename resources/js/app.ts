import { createInertiaApp } from '@inertiajs/vue3';
import { createApp, h, type DefineComponent } from 'vue';

const pages = import.meta.glob<{ default: DefineComponent }>('./Pages/**/*.vue');

void createInertiaApp({
    title: (title) => (title ? `${title} · AI YouTube Studio` : 'AI YouTube Studio'),
    resolve: async (name) => {
        const load = pages[`./Pages/${name}.vue`];
        if (!load) throw new Error(`Page not found: ${name}`);
        return (await load()).default;
    },
    setup: ({ el, App, props, plugin }) => {
        if (el) createApp({ render: () => h(App, props) }).use(plugin).mount(el);
    },
    progress: { color: '#0b6b6b' },
});
