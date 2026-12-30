<script setup lang="ts">
import { Check } from '@lucide/vue';
import { dollars } from '@/lib/plans';
import type { PlanOffer } from '@/lib/plans';

/** One monthly plan. The button or note under it is up to the page. */
defineProps<{ plan: PlanOffer; current?: boolean }>();
</script>

<template>
    <div
        class="relative flex flex-col surface p-5"
        :class="
            current
                ? 'border-emerald-500/50 ring-1 ring-emerald-500/30'
                : plan.highlighted
                  ? 'border-primary/50 ring-1 ring-primary/30'
                  : ''
        "
    >
        <div class="flex items-center justify-between gap-2">
            <h3 class="font-semibold">{{ plan.name }}</h3>
            <span
                v-if="current || plan.highlighted"
                class="rounded-full px-2.5 py-0.5 text-xs font-medium"
                :class="
                    current
                        ? 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-300'
                        : 'bg-primary/10 text-primary'
                "
                >{{ current ? 'Your plan' : 'Most popular' }}</span
            >
        </div>
        <p v-if="plan.description" class="mt-1 text-sm text-muted-foreground">
            {{ plan.description }}
        </p>
        <p class="mt-4">
            <span class="text-3xl font-semibold tabular-nums">{{
                dollars(plan.price_cents)
            }}</span>
            <span class="text-sm text-muted-foreground"> a month</span>
        </p>
        <p class="mt-1 text-sm">
            <strong>{{ dollars(plan.credit_cents) }}</strong> call
            credit<template v-if="plan.minutes"
                >, about
                {{ plan.minutes.toLocaleString('en') }} minutes</template
            >
        </p>
        <ul class="mt-4 mb-5 grid gap-2 text-sm">
            <li class="flex gap-2">
                <Check class="mt-0.5 size-4 shrink-0 text-emerald-600" />{{
                    dollars(plan.per_minute_cents)
                }}
                a minute
            </li>
            <li v-for="o in plan.offers" :key="o" class="flex gap-2">
                <Check class="mt-0.5 size-4 shrink-0 text-emerald-600" />{{ o }}
            </li>
        </ul>
        <div class="mt-auto"><slot /></div>
    </div>
</template>
