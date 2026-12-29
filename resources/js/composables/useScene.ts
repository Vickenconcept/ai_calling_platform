import { onBeforeUnmount, onMounted, ref } from 'vue';
import type { Ref } from 'vue';

/**
 * A clock for an animated scene: seconds that loop, running only while the scene is on screen. For someone who
 * prefers no motion it stays at `rest`, a moment when everything is in place.
 */
export function useScene(
    root: Ref<HTMLElement | null>,
    length: number,
    rest: number,
) {
    const t = ref(rest);
    let timer: ReturnType<typeof setInterval> | undefined;
    let watcher: IntersectionObserver | undefined;
    let visible = false;

    onMounted(() => {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return;
        }

        watcher = new IntersectionObserver(
            ([entry]) => {
                if (entry.isIntersecting && !visible) {
                    t.value = 0;
                }

                visible = entry.isIntersecting;
            },
            { threshold: 0.25 },
        );

        if (root.value) {
            watcher.observe(root.value);
        }

        timer = setInterval(() => {
            if (visible && !document.hidden) {
                t.value = (t.value + 0.1) % length;
            }
        }, 100);
    });
    onBeforeUnmount(() => {
        clearInterval(timer);
        watcher?.disconnect();
    });

    return { t, restart: () => (t.value = 0) };
}
