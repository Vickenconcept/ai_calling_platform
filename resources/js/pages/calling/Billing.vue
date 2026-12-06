<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Clock, PhoneCall, Wallet } from '@lucide/vue';
import EmptyState from '@/components/calling/EmptyState.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import StatCard from '@/components/calling/StatCard.vue';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Billing & usage', href: '#' }] },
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
const money = (c: number) => (c / 100).toFixed(2);
</script>

<template>
    <Head title="Billing & usage" />
    <div class="flex flex-1 flex-col gap-6 p-4">
        <PageHeader
            title="Billing & usage"
            :description="`Calls are billed per started minute at ${money(pricePerMinuteCents)}.`"
        />
        <div class="grid gap-4 sm:grid-cols-3">
            <StatCard
                :icon="Wallet"
                label="Balance"
                :value="money(balanceCents)"
            />
            <StatCard
                :icon="PhoneCall"
                label="Calls this month"
                :value="month.calls"
            />
            <StatCard
                :icon="Clock"
                label="Minutes this month"
                :value="month.minutes"
                :hint="`${money(month.spentCents)} spent`"
            />
        </div>
        <EmptyState v-if="!entries.length" title="No usage yet" />
        <div v-else class="overflow-hidden rounded-xl border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left text-muted-foreground">
                    <tr>
                        <th class="p-3">Date</th>
                        <th class="p-3">Item</th>
                        <th class="p-3 text-right">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="e in entries" :key="e.id" class="border-t">
                        <td class="p-3">
                            {{ new Date(e.created_at).toLocaleDateString() }}
                        </td>
                        <td class="p-3">
                            {{ e.description ?? e.type.replaceAll('_', ' ') }}
                        </td>
                        <td
                            class="p-3 text-right tabular-nums"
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
