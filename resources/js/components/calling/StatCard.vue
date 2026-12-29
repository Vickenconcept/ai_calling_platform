<script setup lang="ts">
import type { Component } from 'vue';

withDefaults(
    defineProps<{
        icon: Component;
        label: string;
        value: string | number;
        hint?: string;
        /** Change against the period before, when there is one to compare with. */
        delta?: number | null;
        tone?: 'blue' | 'violet' | 'emerald' | 'amber';
        index?: number;
    }>(),
    { tone: 'blue', hint: undefined, index: 0, delta: null },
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
        class="relative flex min-w-0 animate-rise flex-col gap-2 overflow-hidden surface surface-hover p-4"
        :style="{ '--i': index }"
    >
        <div class="relative flex items-center justify-between gap-2">
            <span class="truncate text-sm font-medium text-muted-foreground">{{
                label
            }}</span>
            <span
                class="flex size-8 shrink-0 items-center justify-center rounded-lg"
                :class="tones[tone]"
                ><component :is="icon" class="size-4"
            /></span>
        </div>
        <div>
            <div class="flex flex-wrap items-baseline gap-x-2">
                <span
                    class="text-3xl font-semibold tracking-tight tabular-nums"
                    >{{ value }}</span
                >
                <span
                    v-if="delta !== null"
                    class="rounded-md px-1.5 py-0.5 text-xs font-semibold tabular-nums"
                    :class="
                        delta > 0
                            ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'
                            : delta < 0
                              ? 'bg-rose-500/15 text-rose-700 dark:text-rose-300'
                              : 'bg-muted text-muted-foreground'
                    "
                    :title="'Against the 7 days before'"
                    >{{ delta > 0 ? '+' : '' }}{{ delta }}</span
                >
            </div>
            <p v-if="hint" class="mt-1 text-xs text-muted-foreground">
                {{ hint }}
            </p>
        </div>
        <div v-if="$slots.default" class="mt-auto flex min-h-12 items-end">
            <div class="w-full"><slot /></div>
        </div>
    </div>
</template>
