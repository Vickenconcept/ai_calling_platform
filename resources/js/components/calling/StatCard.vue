<script setup lang="ts">
import type { Component } from 'vue';

defineProps<{
    icon: Component;
    label: string;
    value: string | number;
    hint?: string;
}>();
</script>

<template>
    <div class="rounded-xl border bg-card p-4">
        <div class="flex items-center gap-2 text-sm text-muted-foreground">
            <component :is="icon" class="size-4" />
            {{ label }}
        </div>
        <div class="mt-2 text-2xl font-semibold tabular-nums">{{ value }}</div>
        <div v-if="hint" class="mt-1 text-xs text-muted-foreground">
            {{ hint }}
        </div>
    </div>
</template>
