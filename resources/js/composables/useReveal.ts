import { onBeforeUnmount, onMounted } from 'vue';
import type { Ref } from 'vue';

/**
 * Lets anything marked `data-reveal` rise into place as it is scrolled to. Things are only hidden once this runs,
 * so without scripts, or with motion turned off, everything is simply there.
 */
export function useReveal(root: Ref<HTMLElement | null>) {
    let watcher: IntersectionObserver | undefined;

    onMounted(() => {
        const page = root.value;

        if (
            !page ||
            window.matchMedia('(prefers-reduced-motion: reduce)').matches
        ) {
            return;
        }

        watcher = new IntersectionObserver(
            (entries) =>
                entries.forEach((entry) => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('shown');
                        watcher?.unobserve(entry.target);
                    }
                }),
            { threshold: 0.12 },
        );
        page.querySelectorAll('[data-reveal]').forEach((el) =>
            watcher?.observe(el),
        );
        page.classList.add('motion');
    });
    onBeforeUnmount(() => watcher?.disconnect());
}
