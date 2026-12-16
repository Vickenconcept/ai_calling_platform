<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{ name: string }>();

const tones = [
    'bg-sky-500/15 text-sky-600 dark:text-sky-300',
    'bg-violet-500/15 text-violet-600 dark:text-violet-300',
    'bg-emerald-500/15 text-emerald-600 dark:text-emerald-300',
    'bg-amber-500/15 text-amber-600 dark:text-amber-300',
    'bg-rose-500/15 text-rose-600 dark:text-rose-300',
];
const initials = computed(
    () =>
        props.name
            .split(' ')
            .map((w) => w.match(/[a-z]/i)?.[0] ?? '')
            .join('')
            .slice(0, 2)
            .toUpperCase() || '#',
);
const tone = computed(
    () =>
        tones[
            [...props.name].reduce((n, c) => n + c.charCodeAt(0), 0) %
                tones.length
        ],
);
</script>

<template>
    <span
        class="grid size-10 shrink-0 place-items-center rounded-full text-sm font-semibold"
        :class="tone"
        >{{ initials }}</span
    >
</template>
