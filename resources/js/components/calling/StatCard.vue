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
    blue: 'bg-sky-500/15 text-sky-600 dark:text-sky-300',
    violet: 'bg-violet-500/15 text-violet-600 dark:text-violet-300',
    emerald: 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-300',
    amber: 'bg-amber-500/15 text-amber-600 dark:text-amber-300',
};
</script>

<template>
    <div
        class="flex min-w-0 surface-hover animate-rise flex-col gap-3 surface p-4 sm:p-5"
        :style="{ '--i': index }"
    >
        <div class="flex items-center justify-between gap-2">
            <span class="truncate text-sm font-medium text-muted-foreground">{{
                label
            }}</span>
            <span
                class="flex size-9 shrink-0 items-center justify-center rounded-xl"
                :class="tones[tone]"
                ><component :is="icon" class="size-4"
            /></span>
        </div>
        <div>
            <div class="text-3xl font-semibold tracking-tight tabular-nums">
                {{ value }}
            </div>
            <p v-if="hint" class="mt-1 text-xs text-muted-foreground">
                {{ hint }}
            </p>
        </div>
        <div v-if="$slots.default" class="mt-auto flex min-h-14 items-end">
            <div class="w-full"><slot /></div>
        </div>
    </div>
</template>
