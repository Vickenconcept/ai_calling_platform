<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2, Users, Wallet } from '@lucide/vue';
import { computed, ref } from 'vue';
import AppModal from '@/components/calling/AppModal.vue';
import EmptyState from '@/components/calling/EmptyState.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import SectionTabs from '@/components/calling/SectionTabs.vue';
import StatCard from '@/components/calling/StatCard.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
import Toggle from '@/components/calling/Toggle.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCallingNav } from '@/composables/useCallingNav';
import { dollars } from '@/lib/plans';

const { adminTabs } = useCallingNav();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Platform', href: '/admin/numbers' }] },
});

type Plan = {
    id: number;
    name: string;
    description: string | null;
    price_cents: number;
    credit_cents: number;
    price_cents_per_minute: number | null;
    rollover: boolean;
    max_agents: number | null;
    max_concurrent: number | null;
    daily_call_limit: number | null;
    own_number: boolean;
    features: string[] | null;
    highlighted: boolean;
    is_active: boolean;
    subscriptions_count: number;
};
const props = defineProps<{
    plans: Plan[];
    totals: { customers: number; monthly_cents: number };
    pricePerMinuteCents: number;
    ceiling: number;
}>();

type Box = number | string;
const empty = {
    name: '',
    description: '',
    price: '' as Box,
    credit: '' as Box,
    per_minute: '' as Box,
    rollover: false,
    max_agents: '' as Box,
    max_concurrent: '' as Box,
    daily_call_limit: '' as Box,
    own_number: false,
    features: '',
    highlighted: false,
    is_active: true,
};
const open = ref(false);
const editing = ref<Plan | null>(null);
const form = useForm({ ...empty });
const show = (plan: Plan | null) => {
    editing.value = plan;
    form.clearErrors();
    Object.assign(
        form,
        plan
            ? {
                  name: plan.name,
                  description: plan.description ?? '',
                  price: plan.price_cents / 100,
                  credit: plan.credit_cents / 100,
                  per_minute: plan.price_cents_per_minute
                      ? plan.price_cents_per_minute / 100
                      : '',
                  rollover: plan.rollover,
                  max_agents: plan.max_agents ?? '',
                  max_concurrent: plan.max_concurrent ?? '',
                  daily_call_limit: plan.daily_call_limit ?? '',
                  own_number: plan.own_number,
                  features: (plan.features ?? []).join('\n'),
                  highlighted: plan.highlighted,
                  is_active: plan.is_active,
              }
            : empty,
    );
    open.value = true;
};
// Money is typed in dollars and stored in cents. An empty box means no limit, or the platform's own value.
const cents = (v: Box) => (v === '' ? null : Math.round(Number(v) * 100));
const orNull = (v: Box) => (v === '' ? null : Number(v));
const save = () => {
    const options = {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    };
    form.transform((d) => ({
        name: d.name,
        description: d.description,
        price_cents: cents(d.price),
        credit_cents: cents(d.credit),
        price_cents_per_minute: cents(d.per_minute),
        rollover: d.rollover,
        max_agents: orNull(d.max_agents),
        max_concurrent: orNull(d.max_concurrent),
        daily_call_limit: orNull(d.daily_call_limit),
        own_number: d.own_number,
        features: d.features
            .split('\n')
            .map((f) => f.trim())
            .filter(Boolean),
        highlighted: d.highlighted,
        is_active: d.is_active,
    }));

    if (editing.value) {
        form.put(`/admin/plans/${editing.value.id}`, options);
    } else {
        form.post('/admin/plans', options);
    }
};
const rate = computed(
    () => cents(form.per_minute) || props.pricePerMinuteCents || 0,
);
const minutes = computed(() =>
    rate.value ? Math.floor((cents(form.credit) ?? 0) / rate.value) : 0,
);
const planMinutes = (p: Plan) => {
    const each = p.price_cents_per_minute ?? props.pricePerMinuteCents;

    return each ? Math.floor(p.credit_cents / each) : 0;
};
const allows = (p: Plan) =>
    [
        p.max_agents
            ? `${p.max_agents} ${p.max_agents === 1 ? 'agent' : 'agents'}`
            : 'Any number of agents',
        p.max_concurrent
            ? `${p.max_concurrent} ${p.max_concurrent === 1 ? 'call' : 'calls'} at once`
            : '',
        p.daily_call_limit ? `${p.daily_call_limit} calls a day` : '',
        p.own_number ? 'Own number' : '',
        p.rollover ? 'Credit is kept' : '',
    ].filter(Boolean);
const remove = (p: Plan) =>
    confirm(`Delete the ${p.name} plan?`) &&
    router.delete(`/admin/plans/${p.id}`, { preserveScroll: true });
</script>

<template>
    <Head title="Plans" />
    <div class="flex flex-1 flex-col gap-6 p-6">
        <PageHeader
            title="Platform"
            description="The monthly plans customers choose from."
        >
            <Button class="rounded-full" @click="show(null)"
                ><Plus />New plan</Button
            >
        </PageHeader>
        <div><SectionTabs :tabs="adminTabs" /></div>

        <template v-if="plans.length">
            <div class="grid gap-4 sm:grid-cols-2">
                <StatCard
                    :index="0"
                    :icon="Users"
                    label="Customers on a plan"
                    :value="totals.customers"
                />
                <StatCard
                    :index="1"
                    tone="emerald"
                    :icon="Wallet"
                    label="Renewing each month"
                    :value="dollars(totals.monthly_cents)"
                />
            </div>
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                <div
                    v-for="p in plans"
                    :key="p.id"
                    class="flex flex-col surface p-5"
                    :class="p.is_active ? '' : 'opacity-70'"
                >
                    <div class="flex items-center gap-2">
                        <h2 class="mr-auto truncate font-semibold">
                            {{ p.name }}
                        </h2>
                        <StatusBadge
                            v-if="p.highlighted"
                            status="note"
                            label="Most popular"
                        />
                        <StatusBadge
                            :status="p.is_active ? 'active' : 'draft'"
                            :label="p.is_active ? 'On offer' : 'Hidden'"
                        />
                    </div>
                    <p class="mt-3">
                        <span class="text-2xl font-semibold tabular-nums">{{
                            dollars(p.price_cents)
                        }}</span>
                        <span class="text-sm text-muted-foreground">
                            a month</span
                        >
                    </p>
                    <p class="mt-1 text-sm">
                        {{ dollars(p.credit_cents) }} credit, about
                        {{ planMinutes(p).toLocaleString('en') }} minutes
                    </p>
                    <p class="mt-2 mb-4 text-sm text-muted-foreground">
                        {{ allows(p).join(' · ') }}
                    </p>
                    <div
                        class="mt-auto flex items-center gap-1 border-t pt-3 text-sm"
                    >
                        <span class="mr-auto text-muted-foreground"
                            >{{ p.subscriptions_count }}
                            {{
                                p.subscriptions_count === 1
                                    ? 'customer'
                                    : 'customers'
                            }}</span
                        >
                        <Button size="sm" variant="ghost" @click="show(p)"
                            ><Pencil />Edit</Button
                        >
                        <Button
                            size="icon"
                            variant="ghost"
                            :aria-label="`Delete ${p.name}`"
                            @click="remove(p)"
                            ><Trash2
                        /></Button>
                    </div>
                </div>
            </div>
        </template>
        <EmptyState
            v-else
            title="No plans yet"
            description="Until you add one, customers buy credit as they need it. Once a plan is on offer, new customers choose a plan first and buy extra credit on top."
        >
            <Button class="rounded-full" @click="show(null)"
                ><Plus />New plan</Button
            >
        </EmptyState>

        <AppModal
            v-model:open="open"
            wide
            :title="editing ? `Edit ${editing.name}` : 'New plan'"
            :description="
                editing?.subscriptions_count
                    ? 'Customers already on it keep the price and credit they agreed to. Everything else changes for them too.'
                    : undefined
            "
        >
            <form id="plan" class="grid gap-5" @submit.prevent="save">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="plan-name">Name</Label>
                        <Input
                            id="plan-name"
                            v-model="form.name"
                            placeholder="e.g. Starter"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="plan-about">Who it is for</Label>
                        <Input
                            id="plan-about"
                            v-model="form.description"
                            placeholder="e.g. For one small team"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="plan-price">Price a month ($)</Label>
                        <Input
                            id="plan-price"
                            v-model="form.price"
                            type="number"
                            step="0.01"
                            min="1"
                            placeholder="e.g. 30"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="plan-credit"
                            >Call credit each month ($)</Label
                        >
                        <Input
                            id="plan-credit"
                            v-model="form.credit"
                            type="number"
                            step="0.01"
                            min="0"
                            placeholder="e.g. 30"
                        />
                    </div>
                </div>
                <p v-if="form.credit !== ''" class="text-sm">
                    That is about
                    <strong>{{ minutes.toLocaleString('en') }} minutes</strong>
                    at {{ dollars(rate) }} each.
                </p>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="plan-minute">Price per minute ($)</Label>
                        <Input
                            id="plan-minute"
                            v-model="form.per_minute"
                            type="number"
                            step="0.01"
                            min="0.01"
                            :placeholder="`Blank for ${dollars(pricePerMinuteCents)}`"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="plan-agents">AI agents</Label>
                        <Input
                            id="plan-agents"
                            v-model="form.max_agents"
                            type="number"
                            min="1"
                            placeholder="Blank for no limit"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="plan-once"
                            >Calls at once (up to {{ ceiling }})</Label
                        >
                        <Input
                            id="plan-once"
                            v-model="form.max_concurrent"
                            type="number"
                            min="1"
                            :max="ceiling"
                            placeholder="Blank for the usual limit"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="plan-daily"
                            >Calls a day in each campaign</Label
                        >
                        <Input
                            id="plan-daily"
                            v-model="form.daily_call_limit"
                            type="number"
                            min="1"
                            placeholder="Blank for the usual limit"
                        />
                    </div>
                </div>

                <div class="grid gap-3 text-sm">
                    <label class="flex items-center gap-3"
                        ><Toggle v-model="form.rollover" />Keep unused credit
                        when the month ends</label
                    >
                    <label class="flex items-center gap-3"
                        ><Toggle v-model="form.own_number" />Can get a phone
                        number of their own (its rent comes from credit)</label
                    >
                    <label class="flex items-center gap-3"
                        ><Toggle v-model="form.highlighted" />Mark as most
                        popular</label
                    >
                    <label class="flex items-center gap-3"
                        ><Toggle v-model="form.is_active" />On offer to
                        customers</label
                    >
                </div>

                <div class="grid gap-2">
                    <Label for="plan-extras"
                        >Other things to list, one on each line</Label
                    >
                    <textarea
                        id="plan-extras"
                        v-model="form.features"
                        rows="3"
                        placeholder="e.g. Help on WhatsApp"
                        class="rounded-md border bg-transparent px-3 py-2 text-sm outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    />
                    <p class="text-xs text-muted-foreground">
                        These are only shown. The app does not check them.
                    </p>
                </div>
                <p
                    v-for="(message, key) in form.errors"
                    :key="key"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    {{ message }}
                </p>
            </form>
            <template #footer>
                <Button variant="ghost" @click="open = false">Cancel</Button>
                <Button type="submit" form="plan" :disabled="form.processing">{{
                    editing ? 'Save' : 'Create plan'
                }}</Button>
            </template>
        </AppModal>
    </div>
</template>
