<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { LogIn, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import SelectField from '@/components/calling/SelectField.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
import Toggle from '@/components/calling/Toggle.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dollars } from '@/lib/plans';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Customers', href: '/admin/users' }] },
});

const props = defineProps<{
    account: {
        id: number;
        name: string;
        email: string;
        verified: boolean;
        suspended: boolean;
        admin: boolean;
        self: boolean;
        joined: string;
    };
    plans: {
        id: number;
        name: string;
        price_cents: number;
        credit_cents: number;
    }[];
    workspaces: {
        id: number;
        name: string;
        role: string;
        balance_cents: number;
        plan: {
            name: string;
            price_cents: number;
            ends_at: string;
            renews: boolean;
            past_due: boolean;
        } | null;
        trial: {
            active: boolean;
            days_left: number;
            minutes_used: number;
            minutes_limit: number;
        } | null;
        setup: {
            industry?: string;
            occupation?: string | null;
            business_name?: string;
            role?: string | null;
        } | null;
        numbers: string[];
        agents: number;
        calls: number;
        own_numbers_enabled: boolean;
        own_for_all: boolean;
        requested: boolean;
        request: {
            country?: string;
            business?: string;
            reason?: string;
            setup?: string;
        } | null;
        shared: string[];
        limits: {
            own: Partial<Record<LimitKey, number | null>>;
            platform: Record<LimitKey, number>;
            effective: Record<LimitKey, number>;
        };
    }[];
}>();

type LimitKey =
    | 'max_concurrent'
    | 'calls_per_minute'
    | 'daily_call_limit'
    | 'max_attempts'
    | 'retry_interval_minutes';
const limitFields: { key: LimitKey; label: string }[] = [
    { key: 'max_concurrent', label: 'Calls at once' },
    { key: 'calls_per_minute', label: 'Calls per minute' },
    { key: 'daily_call_limit', label: 'Calls per day' },
    { key: 'max_attempts', label: 'Tries per contact' },
    { key: 'retry_interval_minutes', label: 'Minutes before a retry' },
];
const limitInputs = ref<Record<number, Record<string, string | number>>>(
    Object.fromEntries(
        props.workspaces.map((w) => [
            w.id,
            Object.fromEntries(
                limitFields.map((f) => [f.key, w.limits.own[f.key] ?? '']),
            ),
        ]),
    ),
);
const saveLimits = (id: number) =>
    router.put(
        `/admin/workspaces/${id}/limits`,
        Object.fromEntries(
            Object.entries(limitInputs.value[id]).map(([k, v]) => [
                k,
                v === '' ? null : v,
            ]),
        ),
        { preserveScroll: true },
    );

const planChoice = ref<Record<number, string>>(
    Object.fromEntries(props.workspaces.map((w) => [w.id, ''])),
);
const givePlan = (id: number, name: string) => {
    const plan = props.plans.find((p) => String(p.id) === planChoice.value[id]);

    if (
        plan &&
        confirm(
            `Give ${name} one month of ${plan.name}, with ${dollars(plan.credit_cents)} credit? They are not charged for this month.`,
        )
    ) {
        router.post(
            `/admin/workspaces/${id}/plan`,
            { plan_id: plan.id },
            {
                preserveScroll: true,
                onSuccess: () => (planChoice.value[id] = ''),
            },
        );
    }
};
const endPlan = (id: number, name: string) =>
    confirm(
        `End the plan of ${name} now? What is left of its credit goes. Extra credit stays.`,
    ) &&
    router.post(
        `/admin/workspaces/${id}/plan`,
        { plan_id: null },
        { preserveScroll: true },
    );

const days = ref<Record<number, string>>({});
const setTrial = (team: number, count: number) =>
    router.post(
        `/admin/workspaces/${team}/trial`,
        { days: count },
        { preserveScroll: true, onSuccess: () => (days.value[team] = '') },
    );
const form = useForm({
    name: props.account.name,
    email: props.account.email,
    password: '',
    verified: props.account.verified,
});
const base = () => `/admin/users/${props.account.id}`;
const save = () =>
    form.put(base(), {
        preserveScroll: true,
        onSuccess: () => form.reset('password'),
    });
const signInAs = () => router.post(`${base()}/impersonate`);
const setSuspended = (suspended: boolean) =>
    confirm(
        suspended
            ? `Suspend ${props.account.name}? They are signed out and cannot sign in.`
            : `Let ${props.account.name} sign in again?`,
    ) &&
    router.put(`${base()}/suspension`, { suspended }, { preserveScroll: true });
const remove = () =>
    confirm(
        `Delete ${props.account.name} and the workspaces only they belong to? This cannot be undone.`,
    ) && router.delete(base());
const amounts = ref<Record<number, string>>({});
const addCredit = (id: number, name: string) =>
    confirm(
        Number(amounts.value[id]) < 0
            ? `Take $${Math.abs(Number(amounts.value[id]))} back from ${name}?`
            : `Add $${amounts.value[id]} to ${name}?`,
    ) &&
    router.post(
        `/admin/workspaces/${id}/credit`,
        { amount: amounts.value[id] },
        { preserveScroll: true, onSuccess: () => delete amounts.value[id] },
    );
const allow = (id: number, enabled: boolean) =>
    router.put(
        `/admin/workspaces/${id}/own-numbers`,
        { enabled },
        { preserveScroll: true },
    );
const callsFrom = (w: { numbers: string[]; shared: string[] }) => {
    if (w.numbers.length) {
        return `Their own number: ${w.numbers.join(', ')}`;
    }

    return w.shared.length
        ? `Your shared number: ${w.shared.join(', ')}`
        : 'Nothing yet';
};
</script>

<template>
    <Head :title="account.name" />
    <div class="flex flex-1 flex-col gap-6 p-6">
        <PageHeader :title="account.name" :description="account.email">
            <StatusBadge v-if="account.admin" status="admin" />
            <StatusBadge
                :status="
                    account.suspended
                        ? 'suspended'
                        : account.verified
                          ? 'active'
                          : 'unverified'
                "
            />
            <template v-if="!account.self && !account.admin">
                <Button
                    v-if="account.verified && !account.suspended"
                    @click="signInAs"
                    ><LogIn />Sign in as</Button
                >
                <Button
                    variant="outline"
                    @click="setSuspended(!account.suspended)"
                    >{{ account.suspended ? 'Reactivate' : 'Suspend' }}</Button
                >
                <Button variant="destructive" @click="remove"
                    ><Trash2 />Delete</Button
                >
            </template>
        </PageHeader>

        <div class="grid items-start gap-6 lg:grid-cols-3">
            <form class="grid gap-4 surface p-6" @submit.prevent="save">
                <h2 class="text-lg font-semibold">Account</h2>
                <div class="grid gap-2">
                    <Label>Name</Label>
                    <Input v-model="form.name" placeholder="Full name" />
                </div>
                <div class="grid gap-2">
                    <Label>Email</Label>
                    <Input
                        v-model="form.email"
                        autocomplete="off"
                        placeholder="name@example.com"
                        type="email"
                    />
                </div>
                <div class="grid gap-2">
                    <Label>New password</Label>
                    <PasswordInput
                        v-model="form.password"
                        autocomplete="new-password"
                        placeholder="Leave blank to keep"
                    />
                </div>
                <div class="flex items-center gap-3 text-sm">
                    <Toggle v-model="form.verified" /> Email verified
                </div>
                <p
                    v-for="(message, key) in form.errors"
                    :key="key"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    {{ message }}
                </p>
                <div>
                    <Button type="submit" :disabled="form.processing"
                        >Save changes</Button
                    >
                </div>
                <p class="text-sm text-muted-foreground">
                    Joined {{ account.joined }}
                </p>
            </form>

            <div class="grid gap-4 lg:col-span-2">
                <div v-for="w in workspaces" :key="w.id" class="surface p-6">
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="font-semibold">{{ w.name }}</h2>
                        <span
                            class="text-sm text-muted-foreground capitalize"
                            >{{ w.role }}</span
                        >
                    </div>
                    <dl class="mt-4 grid grid-cols-3 gap-3 text-sm">
                        <div class="rounded-xl bg-muted/60 p-3">
                            <dt class="text-muted-foreground">Balance</dt>
                            <dd class="text-xl font-semibold">
                                ${{ (w.balance_cents / 100).toFixed(2) }}
                            </dd>
                        </div>
                        <div class="rounded-xl bg-muted/60 p-3">
                            <dt class="text-muted-foreground">Agents</dt>
                            <dd class="text-xl font-semibold">
                                {{ w.agents }}
                            </dd>
                        </div>
                        <div class="rounded-xl bg-muted/60 p-3">
                            <dt class="text-muted-foreground">Calls</dt>
                            <dd class="text-xl font-semibold">{{ w.calls }}</dd>
                        </div>
                    </dl>
                    <form
                        class="mt-4 flex gap-2"
                        @submit.prevent="addCredit(w.id, w.name)"
                    >
                        <Input
                            v-model="amounts[w.id]"
                            type="number"
                            step="0.01"
                            title="Use a minus to take credit back"
                            placeholder="Amount in $"
                            class="w-36"
                        />
                        <Button type="submit" :disabled="!amounts[w.id]">{{
                            Number(amounts[w.id]) < 0
                                ? 'Take back'
                                : 'Add credit'
                        }}</Button>
                    </form>

                    <div
                        v-if="plans.length || w.plan"
                        class="mt-4 flex flex-wrap items-center gap-2 border-t pt-4 text-sm"
                    >
                        <p class="mr-auto text-muted-foreground">
                            <template v-if="w.plan"
                                >{{ w.plan.name }} plan,
                                {{ dollars(w.plan.price_cents) }} a month.
                                {{
                                    w.plan.past_due
                                        ? 'Payment due since'
                                        : w.plan.renews
                                          ? 'Renews'
                                          : 'Ends'
                                }}
                                {{
                                    new Date(
                                        w.plan.ends_at,
                                    ).toLocaleDateString()
                                }}</template
                            >
                            <template v-else>No plan</template>
                        </p>
                        <template v-if="plans.length">
                            <SelectField
                                v-model="planChoice[w.id]"
                                :options="
                                    plans.map((p) => ({
                                        value: String(p.id),
                                        label: p.name,
                                    }))
                                "
                                placeholder="Choose a plan"
                                class="w-44"
                            />
                            <Button
                                size="sm"
                                :disabled="!planChoice[w.id]"
                                @click="givePlan(w.id, w.name)"
                                >Give a month</Button
                            >
                        </template>
                        <Button
                            v-if="w.plan"
                            size="sm"
                            variant="outline"
                            @click="endPlan(w.id, w.name)"
                            >End plan</Button
                        >
                    </div>

                    <div
                        class="mt-4 flex flex-wrap items-center gap-2 border-t pt-4 text-sm"
                    >
                        <p class="mr-auto text-muted-foreground">
                            <template v-if="w.trial?.active"
                                >Free trial: {{ w.trial.days_left }} days left,
                                {{ w.trial.minutes_used }} minutes
                                used</template
                            >
                            <template v-else-if="w.trial"
                                >Free trial ended</template
                            >
                            <template v-else>No free trial</template>
                        </p>
                        <Input
                            v-model="days[w.id]"
                            type="number"
                            min="1"
                            max="365"
                            placeholder="Days"
                            class="w-24"
                        />
                        <Button
                            size="sm"
                            :disabled="!days[w.id]"
                            @click="setTrial(w.id, Number(days[w.id]))"
                            >Add days</Button
                        >
                        <Button
                            v-if="w.trial?.active"
                            size="sm"
                            variant="outline"
                            @click="setTrial(w.id, 0)"
                            >End trial</Button
                        >
                    </div>

                    <form
                        class="mt-4 grid gap-3 border-t pt-4 text-sm"
                        @submit.prevent="saveLimits(w.id)"
                    >
                        <p class="font-medium">Campaign limits</p>
                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                            <label
                                v-for="f in limitFields"
                                :key="f.key"
                                class="grid gap-1"
                            >
                                <span class="text-muted-foreground">{{
                                    f.label
                                }}</span>
                                <Input
                                    v-model="limitInputs[w.id][f.key]"
                                    type="number"
                                    min="1"
                                    :placeholder="`${w.limits.platform[f.key]} (everyone)`"
                                />
                            </label>
                        </div>
                        <p class="text-muted-foreground">
                            Now in use: {{ w.limits.effective.max_concurrent }}
                            at once,
                            {{ w.limits.effective.calls_per_minute }} per
                            minute,
                            {{ w.limits.effective.daily_call_limit }} per day,
                            {{ w.limits.effective.max_attempts }} tries,
                            {{ w.limits.effective.retry_interval_minutes }}
                            minutes between tries. A blank box uses the platform
                            value.
                        </p>
                        <div>
                            <Button type="submit" size="sm">Save limits</Button>
                        </div>
                    </form>

                    <p
                        v-if="w.setup"
                        class="mt-3 text-sm text-muted-foreground"
                    >
                        {{ w.setup.business_name }} ·
                        {{ w.setup.occupation ?? w.setup.industry
                        }}<template v-if="w.setup.role">
                            · {{ w.setup.role }}</template
                        >
                    </p>

                    <div class="mt-4 border-t pt-4 text-sm">
                        <p class="text-muted-foreground">
                            Calls from: {{ callsFrom(w) }}
                        </p>
                        <div
                            v-if="w.requested && !w.own_numbers_enabled"
                            class="mt-3 flex flex-wrap items-center gap-2"
                        >
                            <span class="font-medium"
                                >Asked for their own number</span
                            >
                            <Button size="sm" @click="allow(w.id, true)"
                                >Allow</Button
                            >
                            <Button
                                size="sm"
                                variant="outline"
                                @click="allow(w.id, false)"
                                >Decline</Button
                            >
                            <p
                                v-if="w.request"
                                class="w-full text-muted-foreground"
                            >
                                {{ w.request.business }} ·
                                {{ w.request.country }} ·
                                {{ w.request.reason }}
                            </p>
                        </div>
                        <div
                            v-if="w.requested && w.own_numbers_enabled"
                            class="mt-3 flex flex-wrap items-center gap-2 rounded-xl border border-amber-500/30 bg-amber-500/10 p-3"
                        >
                            <span class="font-medium"
                                >Wants you to set up a
                                {{ w.request?.country }} number</span
                            >
                            <Button as-child size="sm"
                                ><Link :href="`/admin/numbers?register=${w.id}`"
                                    >Add their number</Link
                                ></Button
                            >
                            <Button
                                size="sm"
                                variant="outline"
                                @click="allow(w.id, true)"
                                >Dismiss</Button
                            >
                            <p
                                v-if="w.request"
                                class="w-full text-muted-foreground"
                            >
                                {{ w.request.business }} ·
                                {{ w.request.reason }}
                            </p>
                        </div>
                        <p
                            v-if="!w.requested"
                            class="mt-1 text-muted-foreground"
                        >
                            {{
                                w.own_numbers_enabled
                                    ? 'They can buy a number and pay for it from their credit.'
                                    : 'They use your shared number. Switch this on to let them buy one.'
                            }}
                        </p>
                        <div
                            v-if="!w.requested || w.own_numbers_enabled"
                            class="mt-3 flex items-center gap-3"
                        >
                            <Toggle
                                :model-value="w.own_numbers_enabled"
                                :disabled="w.own_for_all"
                                :aria-label="`${w.name} may buy a number`"
                                @update:model-value="
                                    (value) => allow(w.id, Boolean(value))
                                "
                            />
                            <span>{{
                                w.own_for_all
                                    ? 'Everyone may buy their own number'
                                    : 'May buy their own number'
                            }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
