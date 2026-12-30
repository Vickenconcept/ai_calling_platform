<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Coins, Gift } from '@lucide/vue';
import { computed } from 'vue';
import { useTeamUrl } from '@/composables/useTeamUrl';

const page = usePage();
const credit = computed(() => page.props.credit);
const { teamUrl } = useTeamUrl();

const money = computed(() => {
    const cents = credit.value?.cents ?? 0;

    return `${cents < 0 ? '-' : ''}$${(Math.abs(cents) / 100).toFixed(2)}`;
});
const detail = computed(() => {
    const c = credit.value;

    if (!c) {
        return '';
    }

    if (c.state === 'platform') {
        return 'your platform account';
    }

    if (c.state === 'trial') {
        return `free trial, ${c.trial_days} ${c.trial_days === 1 ? 'day' : 'days'} left`;
    }

    if (c.trial_ended) {
        return 'free trial ended';
    }

    return c.state === 'empty'
        ? c.needs_plan
            ? 'choose a plan'
            : 'add credit'
        : `about ${c.minutes.toLocaleString()} min`;
});
const tone = computed(
    () =>
        ({
            platform: 'bg-primary/15 text-primary',
            trial: 'bg-sky-500/15 text-sky-600 dark:text-sky-300',
            good: 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-300',
            low: 'bg-amber-500/20 text-amber-600 dark:text-amber-300',
            empty: 'bg-rose-500/15 text-rose-600 dark:text-rose-300',
        })[credit.value?.state ?? 'good'],
);
</script>

<template>
    <Link
        v-if="credit"
        :href="teamUrl('/calling/billing')"
        class="flex h-9 items-center gap-2 rounded-md border bg-card pr-3 pl-1.5 text-sm whitespace-nowrap transition-colors hover:bg-accent"
        :aria-label="`Call credit: ${money}, ${detail}. Open billing.`"
        :title="credit.trial_used ?? undefined"
    >
        <span class="grid size-6 place-items-center rounded" :class="tone"
            ><component
                :is="credit.trial_ended ? Gift : Coins"
                class="size-3.5"
        /></span>
        <span class="font-semibold tabular-nums">{{ money }}</span>
        <span class="hidden text-muted-foreground xl:inline">{{ detail }}</span>
        <span
            v-if="credit.trial_ended"
            class="hidden rounded-md bg-amber-500/15 px-2 py-0.5 text-xs font-semibold text-amber-700 sm:inline dark:text-amber-300"
            >{{ credit.needs_plan ? 'Choose a plan' : 'Add credit' }}</span
        >
    </Link>
</template>
