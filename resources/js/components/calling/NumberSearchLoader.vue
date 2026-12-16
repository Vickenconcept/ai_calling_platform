<script setup lang="ts">
import { Check, Phone } from '@lucide/vue';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { Skeleton } from '@/components/ui/skeleton';
import { Spinner } from '@/components/ui/spinner';

defineProps<{ country: string }>();

// A search can take several seconds, so it says what it is doing and keeps moving.
const stages = [
    'Contacting the carrier',
    'Checking which numbers are free',
    'Getting their prices',
];
const stage = ref(0);
let timer: ReturnType<typeof setInterval>;
onMounted(() => {
    timer = setInterval(() => {
        stage.value = Math.min(stage.value + 1, stages.length - 1);
    }, 1800);
});
onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
    <div role="status" class="mt-5 animate-rise">
        <div class="flex flex-col items-center gap-3 text-center">
            <span class="relative grid size-20 place-items-center">
                <span
                    class="absolute inset-0 animate-ping rounded-full bg-primary/15 [animation-duration:2s] motion-reduce:animate-none"
                />
                <span
                    class="absolute inset-2 animate-ping rounded-full bg-primary/20 [animation-delay:0.5s] [animation-duration:2s] motion-reduce:animate-none"
                />
                <span
                    class="relative grid size-12 place-items-center rounded-full bg-gradient-to-br from-sky-500 to-indigo-600 text-white shadow-lg shadow-primary/40"
                    ><Phone class="size-5"
                /></span>
            </span>
            <p class="font-semibold">Finding numbers in {{ country }}</p>
            <ul class="grid justify-items-start gap-1.5 text-sm">
                <li
                    v-for="(text, i) in stages"
                    :key="text"
                    class="flex items-center gap-2 transition-opacity duration-500"
                    :class="i > stage ? 'opacity-40' : ''"
                >
                    <Check v-if="i < stage" class="size-4 text-emerald-500" />
                    <Spinner v-else-if="i === stage" class="text-primary" />
                    <span v-else class="size-4" />
                    <span class="text-muted-foreground">{{ text }}</span>
                </li>
            </ul>
        </div>

        <ul class="mt-5 space-y-2" aria-hidden="true">
            <li
                v-for="n in 3"
                :key="n"
                class="flex items-center justify-between rounded-xl border bg-muted/40 p-3"
                :style="{ opacity: 1 - (n - 1) * 0.28 }"
            >
                <span class="flex items-center gap-3">
                    <Skeleton class="size-8 rounded-full" />
                    <span class="grid gap-1.5">
                        <Skeleton class="h-3.5 w-36" />
                        <Skeleton class="h-3 w-20" />
                    </span>
                </span>
                <Skeleton class="h-8 w-14 rounded-full" />
            </li>
        </ul>
    </div>
</template>
