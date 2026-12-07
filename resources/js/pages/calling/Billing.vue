<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Clock, PhoneCall, Wallet } from '@lucide/vue';
import EmptyState from '@/components/calling/EmptyState.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import SectionTabs from '@/components/calling/SectionTabs.vue';
import StatCard from '@/components/calling/StatCard.vue';
import { useCallingNav } from '@/composables/useCallingNav';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Setup & billing', href: '#' }] },
});
defineProps<{
    balanceCents: number;
    pricePerMinuteCents: number;
    month: { calls: number; minutes: number; spentCents: number };
    entries: {
        id: number;
        type: string;
        quantity: string;
        amount_cents: number;
        description: string | null;
        created_at: string;
    }[];
}>();
const { setupTabs } = useCallingNav();
const money = (c: number) => (c / 100).toFixed(2);
</script>

<template>
    <Head title="Billing & usage" />
    <div class="flex flex-1 flex-col gap-6 p-6">
        <PageHeader
            title="Setup & billing"
            :description="`Calls are billed per started minute at ${money(pricePerMinuteCents)}.`"
        />
        <div><SectionTabs :tabs="setupTabs" /></div>
        <div class="grid gap-4 sm:grid-cols-3">
            <StatCard
                :index="0"
                :icon="Wallet"
                label="Balance"
                :value="money(balanceCents)"
            />
            <StatCard
                :index="1"
                tone="violet"
                :icon="PhoneCall"
                label="Calls this month"
                :value="month.calls"
            />
            <StatCard
                :index="2"
                tone="emerald"
                :icon="Clock"
                label="Minutes this month"
                :value="month.minutes"
                :hint="`${money(month.spentCents)} spent`"
            />
        </div>
        <EmptyState v-if="!entries.length" title="No usage yet" />
        <div v-else class="animate-rise overflow-x-auto surface" style="--i: 3">
            <table class="w-full text-sm">
                <thead
                    class="bg-muted/50 text-left text-xs tracking-wide text-muted-foreground uppercase"
                >
                    <tr>
                        <th class="px-5 py-3">Date</th>
                        <th class="px-5 py-3">Item</th>
                        <th class="px-5 py-3 text-right">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="e in entries"
                        :key="e.id"
                        class="border-t transition-colors hover:bg-accent/50"
                    >
                        <td class="px-5 py-3">
                            {{ new Date(e.created_at).toLocaleDateString() }}
                        </td>
                        <td class="px-5 py-3">
                            {{ e.description ?? e.type.replaceAll('_', ' ') }}
                        </td>
                        <td
                            class="px-5 py-3 text-right tabular-nums"
                            :class="
                                e.amount_cents < 0 ? '' : 'text-emerald-600'
                            "
                        >
                            {{ money(e.amount_cents) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
