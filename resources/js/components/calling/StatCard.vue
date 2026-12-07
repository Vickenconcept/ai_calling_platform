<script setup lang="ts">
import type { Component } from 'vue';

withDefaults(
    defineProps<{
        icon: Component;
        label: string;
        value: string | number;
        hint?: string;
        tone?: 'blue' | 'violet' | 'emerald' | 'amber';
        index?: number;
    }>(),
    { tone: 'blue', hint: undefined, index: 0 },
);

const tones = {
    blue: [
        'from-sky-500/20 to-indigo-500/5',
        'bg-sky-500/15 text-sky-600 dark:text-sky-300',
        'bg-sky-400/30',
    ],
    violet: [
        'from-violet-500/20 to-fuchsia-500/5',
        'bg-violet-500/15 text-violet-600 dark:text-violet-300',
        'bg-violet-400/30',
    ],
    emerald: [
        'from-emerald-500/20 to-teal-500/5',
        'bg-emerald-500/15 text-emerald-600 dark:text-emerald-300',
        'bg-emerald-400/30',
    ],
    amber: [
        'from-amber-500/20 to-orange-500/5',
        'bg-amber-500/15 text-amber-600 dark:text-amber-300',
        'bg-amber-400/30',
    ],
};
</script>

<template>
    <div
        class="relative surface-hover animate-rise overflow-hidden surface p-5"
        :style="{ '--i': index }"
    >
        <div
            class="pointer-events-none absolute inset-0 bg-gradient-to-br"
            :class="tones[tone][0]"
        />
        <div
            class="pointer-events-none absolute -right-8 -bottom-10 size-32 animate-orb rounded-full blur-2xl"
            :class="tones[tone][2]"
        />
        <div class="relative flex items-center justify-between">
            <span class="text-sm text-muted-foreground">{{ label }}</span>
            <span
                class="flex size-9 items-center justify-center rounded-xl"
                :class="tones[tone][1]"
                ><component :is="icon" class="size-4"
            /></span>
        </div>
        <div class="relative mt-3 text-3xl font-semibold tabular-nums">
            {{ value }}
        </div>
        <div v-if="hint" class="relative mt-1 text-xs text-muted-foreground">
            {{ hint }}
        </div>
    </div>
</template>
