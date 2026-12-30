<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Clock, LoaderCircle, Lock, PhoneCall, Wallet } from '@lucide/vue';
import { computed } from 'vue';
import EmptyState from '@/components/calling/EmptyState.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import PlanPanel from '@/components/calling/PlanPanel.vue';
import type { CurrentPlan } from '@/components/calling/PlanPanel.vue';
import SectionTabs from '@/components/calling/SectionTabs.vue';
import StatCard from '@/components/calling/StatCard.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCallingNav } from '@/composables/useCallingNav';
import { useTeamUrl } from '@/composables/useTeamUrl';
import type { PlanOffer } from '@/lib/plans';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Setup & billing', href: '#' }] },
});
const props = defineProps<{
    gateways: {
        key: string;
        label: string;
        currency: string;
        per_usd: number;
    }[];
    limits: { min: number; max: number };
    balanceCents: number;
    plans: PlanOffer[];
    subscription: CurrentPlan | null;
    needsPlan: boolean;
    graceDays: number;
    canManagePlan: boolean;
    isPlatform: boolean;
    supportEmail: string | null;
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
const money = (c: number) =>
    `${c < 0 ? '-' : ''}$${(Math.abs(c) / 100).toFixed(2)}`;

const { teamUrl } = useTeamUrl();
const presets = [5, 10, 25, 50];
const form = useForm({ amount: 10, gateway: props.gateways[0]?.key ?? '' });
const chosen = computed(() =>
    props.gateways.find((g) => g.key === form.gateway),
);
const charge = computed(() =>
    chosen.value && Number(form.amount) > 0
        ? new Intl.NumberFormat(undefined, {
              style: 'currency',
              currency: chosen.value.currency,
          }).format(Number(form.amount) * chosen.value.per_usd)
        : '',
);
const minutes = computed(() =>
    props.pricePerMinuteCents > 0
        ? Math.floor((Number(form.amount) * 100) / props.pricePerMinuteCents)
        : 0,
);
const pay = () =>
    form.post(teamUrl('/calling/billing/pay'), { preserveScroll: true });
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
        <div v-if="isPlatform" class="flex gap-3 surface p-5">
            <span
                class="grid size-10 shrink-0 place-items-center rounded-xl bg-primary/10 text-primary"
                ><Wallet class="size-5"
            /></span>
            <div>
                <h2 class="font-semibold">This is your own workspace</h2>
                <p class="mt-1 max-w-2xl text-sm text-muted-foreground">
                    It calls without credit, because you pay the services
                    directly. Customers see a form here to buy credit by card{{
                        gateways.length
                            ? '. You can see it by signing in as one of them.'
                            : ', but not yet: PAYSTACK_SECRET_KEY is missing from the server settings.'
                    }}
                </p>
            </div>
        </div>
        <PlanPanel
            v-if="!isPlatform && (plans.length || subscription)"
            :plans="plans"
            :current="subscription"
            :gateways="gateways"
            :can-manage="canManagePlan"
            :grace-days="graceDays"
            :support-email="supportEmail"
        />
        <form
            v-if="!isPlatform && !needsPlan && gateways.length"
            class="grid gap-4 surface p-5"
            @submit.prevent="pay"
        >
            <div>
                <h2 class="text-lg font-semibold">
                    {{ subscription ? 'Add extra credit' : 'Add credit' }}
                </h2>
                <p class="text-sm text-muted-foreground">
                    {{
                        balanceCents <= 0
                            ? 'Your balance is empty. Add credit to keep calling.'
                            : subscription && !subscription.plan.rollover
                              ? 'For when the credit in your plan is not enough. It does not end with the month.'
                              : 'Credit is added as soon as the payment is confirmed.'
                    }}
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <button
                    v-for="p in presets"
                    :key="p"
                    type="button"
                    :aria-pressed="Number(form.amount) === p"
                    class="rounded-full border px-5 py-2 text-sm font-semibold transition"
                    :class="
                        Number(form.amount) === p
                            ? 'border-primary bg-primary text-primary-foreground'
                            : 'bg-card hover:border-primary/40'
                    "
                    @click="form.amount = p"
                >
                    ${{ p }}
                </button>
            </div>
            <div class="grid gap-2 sm:max-w-xs">
                <Label for="amount">Or type an amount in dollars</Label>
                <Input
                    id="amount"
                    v-model="form.amount"
                    placeholder="e.g. 20"
                    type="number"
                    step="0.01"
                    :min="limits.min"
                    :max="limits.max"
                />
            </div>
            <div v-if="gateways.length > 1" class="flex flex-wrap gap-4">
                <label
                    v-for="g in gateways"
                    :key="g.key"
                    class="flex items-center gap-2 text-sm"
                >
                    <input
                        v-model="form.gateway"
                        type="radio"
                        :value="g.key"
                        class="accent-primary"
                    />
                    {{ g.label }}
                </label>
            </div>
            <p v-if="charge" class="text-sm">
                You pay <strong>{{ charge }}</strong><template v-if="minutes">
                    for about {{ minutes }} call minutes</template
                >.
            </p>
            <p
                v-if="form.errors.amount"
                role="alert"
                class="text-sm text-destructive"
            >
                {{ form.errors.amount }}
            </p>
            <div class="flex flex-wrap items-center gap-3">
                <Button
                    type="submit"
                    class="rounded-full px-6"
                    :disabled="form.processing"
                >
                    <LoaderCircle
                        v-if="form.processing"
                        class="size-4 animate-spin"
                    />
                    Pay with {{ chosen?.label }}
                </Button>
                <span
                    class="flex items-center gap-1.5 text-xs text-muted-foreground"
                    ><Lock class="size-3.5" /> You enter card details on
                    {{ chosen?.label }}, not here.</span
                >
            </div>
        </form>
        <div
            v-else-if="!isPlatform && !needsPlan"
            class="flex gap-3 surface p-5"
        >
            <span
                class="grid size-10 shrink-0 place-items-center rounded-xl bg-amber-500/15 text-amber-600 dark:text-amber-300"
                ><Wallet class="size-5"
            /></span>
            <div>
                <h2 class="font-semibold">
                    {{
                        balanceCents <= 0
                            ? 'Your balance is empty'
                            : 'Need more credit?'
                    }}
                </h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    Paying by card is not switched on yet.
                    <template v-if="supportEmail">
                        Write to
                        <a
                            :href="`mailto:${supportEmail}?subject=Add credit`"
                            class="font-medium text-primary underline underline-offset-4"
                            >{{ supportEmail }}</a
                        >
                        and we add it for you.
                    </template>
                    <template v-else>Ask us and we add it for you.</template>
                    It shows here straight away.
                </p>
            </div>
        </div>
        <EmptyState
            v-if="!entries.length"
            title="No usage yet"
            description="Each billed call is listed here."
        />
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
