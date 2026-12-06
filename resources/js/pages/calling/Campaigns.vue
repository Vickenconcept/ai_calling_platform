<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Pause, Play } from '@lucide/vue';
import { computed } from 'vue';
import EmptyState from '@/components/calling/EmptyState.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import SelectField from '@/components/calling/SelectField.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTeamUrl } from '@/composables/useTeamUrl';

defineOptions({ layout: { breadcrumbs: [{ title: 'Campaigns', href: '#' }] } });

type Row = {
    id: number;
    name: string;
    status: string;
    agent?: { name: string };
    total: number;
    pending: number;
    completed: number;
    calling_hours_start: string;
    calling_hours_end: string;
    timezone: string;
};
const props = defineProps<{
    campaigns: Row[];
    agents: { id: number; name: string }[];
    numbers: { id: number; e164: string; label: string | null }[];
    defaults: Record<string, string | number | number[]>;
    contactCount: number;
}>();
const { teamUrl } = useTeamUrl();

const d = props.defaults;
const form = useForm({
    name: '',
    agent_id: '',
    phone_number_id: '',
    timezone: String(d.timezone),
    calling_hours_start: String(d.calling_hours_start),
    calling_hours_end: String(d.calling_hours_end),
    calling_days: d.calling_days as number[],
    max_concurrent: Number(d.max_concurrent),
    daily_call_limit: Number(d.daily_call_limit),
    calls_per_minute: Number(d.calls_per_minute),
    max_attempts: Number(d.max_attempts),
    retry_interval_minutes: Number(d.retry_interval_minutes),
    all_contacts: true,
});
const days = [
    [1, 'Mon'],
    [2, 'Tue'],
    [3, 'Wed'],
    [4, 'Thu'],
    [5, 'Fri'],
    [6, 'Sat'],
    [7, 'Sun'],
] as const;
const agentOptions = computed(() =>
    props.agents.map((a) => ({ value: String(a.id), label: a.name })),
);
const numberOptions = computed(() =>
    props.numbers.map((n) => ({
        value: String(n.id),
        label: n.label ? `${n.label} (${n.e164})` : n.e164,
    })),
);
const toggleDay = (n: number) =>
    (form.calling_days = form.calling_days.includes(n)
        ? form.calling_days.filter((x) => x !== n)
        : [...form.calling_days, n].sort());

const create = () =>
    form.post(teamUrl('/calling/campaigns'), {
        preserveScroll: true,
        onSuccess: () => form.reset('name'),
    });
const act = (c: Row, action: 'start' | 'pause') =>
    router.post(
        teamUrl(`/calling/campaigns/${c.id}/${action}`),
        {},
        { preserveScroll: true },
    );
</script>

<template>
    <Head title="Campaigns" />
    <div class="flex flex-1 flex-col gap-6 p-4">
        <PageHeader
            title="Campaigns"
            description="Call a list of contacts on a schedule, with retries and safe limits."
        />

        <form
            class="grid gap-4 rounded-xl border bg-card p-5 md:grid-cols-3"
            @submit.prevent="create"
        >
            <div class="grid gap-2 md:col-span-3">
                <Label>Campaign name</Label
                ><Input v-model="form.name" placeholder="December follow-ups" />
                <p v-if="form.errors.name" class="text-sm text-destructive">
                    {{ form.errors.name }}
                </p>
            </div>
            <div class="grid gap-2">
                <Label>Agent (published)</Label
                ><SelectField
                    v-model="form.agent_id"
                    :options="agentOptions"
                    placeholder="Choose an agent"
                />
                <p v-if="form.errors.agent_id" class="text-sm text-destructive">
                    {{ form.errors.agent_id }}
                </p>
            </div>
            <div class="grid gap-2">
                <Label>Call from</Label
                ><SelectField
                    v-model="form.phone_number_id"
                    :options="numberOptions"
                    placeholder="Choose a number"
                />
            </div>
            <div class="grid gap-2">
                <Label>Time zone</Label><Input v-model="form.timezone" />
            </div>
            <div class="grid gap-2">
                <Label>Calling hours start</Label
                ><Input v-model="form.calling_hours_start" type="time" />
            </div>
            <div class="grid gap-2">
                <Label>Calling hours end</Label
                ><Input v-model="form.calling_hours_end" type="time" />
                <p
                    v-if="form.errors.calling_hours_end"
                    class="text-sm text-destructive"
                >
                    {{ form.errors.calling_hours_end }}
                </p>
            </div>
            <div class="grid gap-2">
                <Label>Calling days</Label>
                <div class="flex flex-wrap gap-1">
                    <Button
                        v-for="[n, label] in days"
                        :key="n"
                        type="button"
                        size="sm"
                        :variant="
                            form.calling_days.includes(n)
                                ? 'default'
                                : 'outline'
                        "
                        @click="toggleDay(n)"
                        >{{ label }}</Button
                    >
                </div>
            </div>
            <div class="grid gap-2">
                <Label>Calls at once</Label
                ><Input
                    v-model.number="form.max_concurrent"
                    type="number"
                    min="1"
                />
            </div>
            <div class="grid gap-2">
                <Label>Calls per day</Label
                ><Input
                    v-model.number="form.daily_call_limit"
                    type="number"
                    min="1"
                />
            </div>
            <div class="grid gap-2">
                <Label>Calls per minute</Label
                ><Input
                    v-model.number="form.calls_per_minute"
                    type="number"
                    min="1"
                />
            </div>
            <div class="grid gap-2">
                <Label>Tries per contact</Label
                ><Input
                    v-model.number="form.max_attempts"
                    type="number"
                    min="1"
                />
            </div>
            <div class="grid gap-2">
                <Label>Wait before retry (minutes)</Label
                ><Input
                    v-model.number="form.retry_interval_minutes"
                    type="number"
                    min="5"
                />
            </div>
            <div class="flex items-end">
                <label class="flex items-center gap-2 text-sm"
                    ><input v-model="form.all_contacts" type="checkbox" /> Add
                    all {{ contactCount }} contacts</label
                >
            </div>
            <div class="md:col-span-3">
                <Button
                    type="submit"
                    :disabled="
                        form.processing ||
                        !form.agent_id ||
                        !form.phone_number_id
                    "
                    >Create campaign</Button
                >
            </div>
        </form>

        <EmptyState
            v-if="!campaigns.length"
            title="No campaigns yet"
            description="Publish an agent, add a number and contacts, then create one above."
        />
        <div v-else class="grid gap-4 md:grid-cols-2">
            <div
                v-for="c in campaigns"
                :key="c.id"
                class="rounded-xl border bg-card p-5"
            >
                <div class="flex items-start justify-between">
                    <div class="font-medium">{{ c.name }}</div>
                    <StatusBadge :status="c.status" />
                </div>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ c.agent?.name }} · {{ c.calling_hours_start }}–{{
                        c.calling_hours_end
                    }}
                    {{ c.timezone }}
                </p>
                <p class="mt-2 text-sm">
                    {{ c.completed }} / {{ c.total }} done ·
                    {{ c.pending }} waiting
                </p>
                <div class="mt-3 flex gap-2">
                    <Button
                        v-if="c.status !== 'running'"
                        size="sm"
                        @click="act(c, 'start')"
                        ><Play />Start</Button
                    >
                    <Button
                        v-else
                        size="sm"
                        variant="outline"
                        @click="act(c, 'pause')"
                        ><Pause />Pause</Button
                    >
                </div>
            </div>
        </div>
    </div>
</template>
