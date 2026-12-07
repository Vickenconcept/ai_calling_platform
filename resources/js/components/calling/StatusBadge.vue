<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{ status: string | null }>();

const tone = computed(() => {
    const s = props.status ?? '';

    if (
        [
            'published',
            'active',
            'running',
            'completed',
            'interested',
            'appointment_booked',
            'granted',
            'default',
        ].includes(s)
    ) {
        return 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-300';
    }

    if (['in_progress', 'dialing', 'queued'].includes(s)) {
        return 'bg-sky-500/12 text-sky-700 dark:text-sky-300';
    }

    if (
        [
            'failed',
            'opted_out',
            'wrong_number',
            'revoked',
            'cancelled',
            'do not call',
        ].includes(s)
    ) {
        return 'bg-rose-500/12 text-rose-700 dark:text-rose-300';
    }

    if (['paused', 'coming soon', 'callback_requested'].includes(s)) {
        return 'bg-amber-500/15 text-amber-700 dark:text-amber-300';
    }

    return 'bg-muted text-muted-foreground';
});
const live = computed(() =>
    ['in_progress', 'dialing'].includes(props.status ?? ''),
);
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium capitalize"
        :class="tone"
    >
        <span
            v-if="live"
            class="size-1.5 animate-live rounded-full bg-emerald-500"
        />
        {{ (status ?? '—').replaceAll('_', ' ') }}
    </span>
</template>
