import { ref } from 'vue';

const dark = ref(typeof document !== 'undefined' && document.documentElement.classList.contains('dark'));

export function useTheme() {
    const toggle = (): void => {
        dark.value = !dark.value;
        document.documentElement.classList.toggle('dark', dark.value);
        try {
            localStorage.setItem('theme', dark.value ? 'dark' : 'light');
        } catch {
            // Private browsing can block storage; the theme then lasts for this visit.
        }
    };

    return { dark, toggle };
}
