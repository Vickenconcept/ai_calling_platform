import { usePage } from '@inertiajs/vue3';
import { watch } from 'vue';
import { toast } from 'vue-sonner';

/** Shows server-side success/error flashes as toasts. Mount once in the app layout. */
export function useFlash(): void {
    const page = usePage();

    watch(
        () => page.props.flash,
        (flash) => {
            if (flash?.success) {
                toast.success(flash.success);
            }

            if (flash?.error) {
                toast.error(flash.error);
            }
        },
        { immediate: true, deep: true },
    );
}
