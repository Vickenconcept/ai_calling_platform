<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Coins } from '@lucide/vue';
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

    return c.state === 'empty'
        ? 'add credit'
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
        class="flex h-9 items-center gap-2 rounded-full border bg-card pr-3.5 pl-1.5 text-sm shadow-xs transition-all duration-200 hover:border-primary/40 hover:shadow-sm active:scale-[0.98]"
        :aria-label="`Call credit: ${money}, ${detail}. Open billing.`"
    >
        <span class="grid size-6 place-items-center rounded-full" :class="tone"
            ><Coins class="size-3.5"
        /></span>
        <span class="font-semibold tabular-nums">{{ money }}</span>
        <span class="hidden text-muted-foreground lg:inline">{{ detail }}</span>
    </Link>
</template>
