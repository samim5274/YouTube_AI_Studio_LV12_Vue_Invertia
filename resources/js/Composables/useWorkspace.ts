import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { Permission, SharedProps } from '@/Types';

/** Hides controls the user cannot use. The server enforces every permission itself. */
export function useWorkspace() {
    const page = usePage<SharedProps>();
    const workspace = computed(() => page.props.workspace);
    const user = computed(() => page.props.auth.user);
    const can = (permission: Permission): boolean => workspace.value?.permissions.includes(permission) ?? false;

    return { workspace, user, can, workspaces: computed(() => page.props.workspaces), flash: computed(() => page.props.flash) };
}
