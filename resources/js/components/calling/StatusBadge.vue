<script setup lang="ts">
import {
    CircleAlert,
    CircleCheck,
    CircleDashed,
    CircleX,
    Clock,
    LoaderCircle,
} from '@lucide/vue';
import { computed } from 'vue';

const props = defineProps<{ status: string | null; label?: string }>();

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
            'admin',
        ].includes(s)
    ) {
        return {
            class: 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-300',
            icon: CircleCheck,
        };
    }

    if (
        [
            'in_progress',
            'dialing',
            'queued',
            'ordering',
            'connecting',
            'in_review',
        ].includes(s)
    ) {
        return {
            class: 'bg-sky-500/12 text-sky-700 dark:text-sky-300',
            icon: LoaderCircle,
        };
    }

    if (
        [
            'failed',
            'opted_out',
            'wrong_number',
            'revoked',
            'cancelled',
            'do not call',
            'error',
            'declined',
            'suspended',
        ].includes(s)
    ) {
        return {
            class: 'bg-rose-500/12 text-rose-700 dark:text-rose-300',
            icon: CircleX,
        };
    }

    if (
        [
            'paused',
            'callback_requested',
            'hung_up',
            'needs_setup',
            'awaiting_documents',
            'action_needed',
            'unverified',
        ].includes(s)
    ) {
        return {
            class: 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
            icon: CircleAlert,
        };
    }

    return {
        class: 'bg-muted text-muted-foreground',
        icon: s === 'draft' ? CircleDashed : Clock,
    };
});
const labels: Record<string, string> = {
    published: 'Live',
    hung_up: 'Hung up early',
    unknown: 'No consent yet',
    granted: 'Agreed',
    revoked: 'Withdrew consent',
};
const shown = computed(() => {
    if (props.label) {
        return props.label;
    }

    const s = props.status ?? '';
    const text = labels[s] ?? s.replaceAll('_', ' ');

    return text ? text.charAt(0).toUpperCase() + text.slice(1) : '—';
});
const live = computed(() =>
    ['in_progress', 'dialing'].includes(props.status ?? ''),
);
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap"
        :class="tone.class"
    >
        <span
            v-if="live"
            class="size-1.5 animate-live rounded-full bg-emerald-500"
        />
        <component :is="tone.icon" v-else class="size-3" />
        {{ shown }}
    </span>
</template>
