<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import PageHeader from '@/components/calling/PageHeader.vue';
import SectionTabs from '@/components/calling/SectionTabs.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
import Toggle from '@/components/calling/Toggle.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCallingNav } from '@/composables/useCallingNav';

const { adminTabs } = useCallingNav();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Platform', href: '/admin/numbers' }] },
});

const props = defineProps<{
    settings: {
        price_cents_per_minute: number;
        number_monthly_cents: number;
        number_markup_percent: number;
        calls_paused: boolean;
        trial_days: number;
        trial_minutes: number;
        test_calls_per_hour: number;
        analysis_monthly_limit: number;
        chat_monthly_limit: number;
        ngn_per_usd: number;
        campaign_max_concurrent: number;
        campaign_calls_per_minute: number;
        campaign_daily_call_limit: number;
        campaign_max_attempts: number;
        campaign_retry_interval_minutes: number;
    };
    ceilings: { max_concurrent: number; calls_per_minute: number };
    services: { label: string; role: string; ready: boolean }[];
}>();

// Prices are typed in dollars and stored in cents.
const form = useForm({
    per_minute: props.settings.price_cents_per_minute / 100,
    number_monthly: props.settings.number_monthly_cents / 100,
    number_markup_percent: props.settings.number_markup_percent,
    calls_paused: props.settings.calls_paused,
    trial_days: props.settings.trial_days,
    trial_minutes: props.settings.trial_minutes,
    test_calls_per_hour: props.settings.test_calls_per_hour,
    analysis_monthly_limit: props.settings.analysis_monthly_limit,
    chat_monthly_limit: props.settings.chat_monthly_limit,
    ngn_per_usd: props.settings.ngn_per_usd,
    campaign_max_concurrent: props.settings.campaign_max_concurrent,
    campaign_calls_per_minute: props.settings.campaign_calls_per_minute,
    campaign_daily_call_limit: props.settings.campaign_daily_call_limit,
    campaign_max_attempts: props.settings.campaign_max_attempts,
    campaign_retry_interval_minutes:
        props.settings.campaign_retry_interval_minutes,
});
const save = () =>
    form
        .transform(({ per_minute, number_monthly, ...data }) => ({
            ...data,
            price_cents_per_minute: Math.round(Number(per_minute) * 100),
            number_monthly_cents: Math.round(Number(number_monthly) * 100),
        }))
        .put('/admin/settings', { preserveScroll: true });
</script>

<template>
    <Head title="Prices" />
    <div class="flex flex-1 flex-col gap-6 p-6">
        <PageHeader
            title="Platform"
            description="Prices, the free trial and the emergency stop."
        />
        <div><SectionTabs :tabs="adminTabs" /></div>

        <div class="grid gap-6 lg:grid-cols-3">
            <form
                class="grid gap-4 surface p-6 lg:col-span-2"
                @submit.prevent="save"
            >
                <h2 class="text-lg font-semibold">Prices</h2>
                <div class="grid items-end gap-4 sm:grid-cols-3">
                    <div class="grid gap-2">
                        <Label>Standard price per minute ($)</Label>
                        <Input
                            v-model="form.per_minute"
                            placeholder="e.g. 0.10"
                            type="number"
                            step="0.01"
                            min="0"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label>Lowest number price per month ($)</Label>
                        <Input
                            v-model="form.number_monthly"
                            placeholder="e.g. 2"
                            type="number"
                            step="0.01"
                            min="0"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label>Markup on number cost (%)</Label>
                        <Input
                            v-model="form.number_markup_percent"
                            placeholder="e.g. 20"
                            type="number"
                            min="0"
                        />
                    </div>
                </div>
                <p class="text-sm text-muted-foreground">
                    Every customer pays the standard price, unless their
                    <Link
                        href="/admin/plans"
                        class="font-medium text-primary underline underline-offset-4"
                        >plan</Link
                    >
                    has its own. A change here applies to everyone else at once,
                    including customers already on a plan.
                </p>
                <p class="text-sm text-muted-foreground">
                    A number sells for the supplier's cost plus the markup, and
                    never below the lowest price.
                </p>
                <div class="grid gap-2 sm:max-w-xs">
                    <Label>Naira charged per US dollar</Label>
                    <Input
                        v-model="form.ngn_per_usd"
                        placeholder="e.g. 1600"
                        type="number"
                        min="1"
                    />
                </div>
                <h2 class="mt-2 text-lg font-semibold">Free trial</h2>
                <div class="grid items-end gap-4 sm:grid-cols-3">
                    <div class="grid gap-2">
                        <Label>Free days for a new account</Label>
                        <Input
                            v-model="form.trial_days"
                            placeholder="e.g. 7"
                            type="number"
                            min="0"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label>Free call minutes</Label>
                        <Input
                            v-model="form.trial_minutes"
                            placeholder="e.g. 10"
                            type="number"
                            min="0"
                        />
                    </div>
                </div>
                <p class="text-sm text-muted-foreground">
                    Changing the days also shortens or lengthens trials still
                    running. 0 days gives no trial. 0 minutes means no limit
                    inside the days, and you pay the carrier for every call.
                </p>
                <h2 class="mt-2 text-lg font-semibold">Test calls</h2>
                <div class="grid gap-2 sm:max-w-xs">
                    <Label>Test calls per account each hour</Label>
                    <Input
                        v-model="form.test_calls_per_hour"
                        placeholder="e.g. 5"
                        type="number"
                        min="1"
                        max="100"
                    />
                </div>
                <p class="text-sm text-muted-foreground">
                    A test call rings the account's own phone. It uses free
                    minutes or credit like any other call.
                </p>
                <h2 class="mt-2 text-lg font-semibold">Campaign limits</h2>
                <div class="grid gap-4 sm:grid-cols-3">
                    <div class="grid gap-2">
                        <Label>Calls at once</Label>
                        <Input
                            v-model="form.campaign_max_concurrent"
                            placeholder="e.g. 3"
                            type="number"
                            min="1"
                            :max="ceilings.max_concurrent"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label>Calls per minute</Label>
                        <Input
                            v-model="form.campaign_calls_per_minute"
                            placeholder="e.g. 10"
                            type="number"
                            min="1"
                            :max="ceilings.calls_per_minute"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label>Calls per day</Label>
                        <Input
                            v-model="form.campaign_daily_call_limit"
                            placeholder="e.g. 200"
                            type="number"
                            min="1"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label>Tries per contact</Label>
                        <Input
                            v-model="form.campaign_max_attempts"
                            placeholder="e.g. 3"
                            type="number"
                            min="1"
                            max="10"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label>Wait before a retry (minutes)</Label>
                        <Input
                            v-model="form.campaign_retry_interval_minutes"
                            placeholder="e.g. 30"
                            type="number"
                            min="5"
                        />
                    </div>
                </div>
                <p class="text-sm text-muted-foreground">
                    Customers do not choose these. They apply to every account
                    and to campaigns already made, unless a plan sets its own
                    calls at once or calls per day. You can also give one
                    account its own numbers on its user page. The system will
                    not go above
                    {{ ceilings.max_concurrent }} calls at once or
                    {{ ceilings.calls_per_minute }} per minute.
                </p>
                <h2 class="mt-2 text-lg font-semibold">Call analysis</h2>
                <div class="grid gap-2 sm:max-w-xs">
                    <Label>Calls read per account each month</Label>
                    <Input
                        v-model="form.analysis_monthly_limit"
                        placeholder="e.g. 500"
                        type="number"
                        min="0"
                    />
                </div>
                <div class="grid gap-2 sm:max-w-xs">
                    <Label>Chat questions per account each month</Label>
                    <Input
                        v-model="form.chat_monthly_limit"
                        placeholder="e.g. 300"
                        type="number"
                        min="0"
                    />
                </div>
                <p class="text-sm text-muted-foreground">
                    You pay the AI service for each one. 0 turns analysis off.
                </p>
                <label class="flex items-center gap-2 text-sm">
                    <Toggle v-model="form.calls_paused" />
                    Stop all calls on the platform
                </label>
                <p
                    v-for="(message, key) in form.errors"
                    :key="key"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    {{ message }}
                </p>
                <div>
                    <Button
                        type="submit"
                        class="rounded-full"
                        :disabled="form.processing"
                        >Save</Button
                    >
                </div>
            </form>

            <div class="surface p-6">
                <h2 class="mb-3 text-lg font-semibold">Services</h2>
                <ul class="space-y-3">
                    <li
                        v-for="s in services"
                        :key="s.label"
                        class="flex items-center justify-between gap-2 text-sm"
                    >
                        <span>
                            <span class="font-medium">{{ s.label }}</span>
                            <span class="block text-muted-foreground">{{
                                s.role
                            }}</span>
                        </span>
                        <StatusBadge
                            :status="s.ready ? 'active' : 'needs_setup'"
                        />
                    </li>
                </ul>
                <p class="mt-4 text-sm text-muted-foreground">
                    API keys are set in .env.
                </p>
            </div>
        </div>
    </div>
</template>
