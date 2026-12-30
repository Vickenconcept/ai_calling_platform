<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Clock,
    DollarSign,
    PhoneCall,
    PhoneIncoming,
    TriangleAlert,
    Timer,
} from '@lucide/vue';
import { computed } from 'vue';
import LineChart from '@/components/calling/charts/LineChart.vue';
import SegmentBar from '@/components/calling/charts/SegmentBar.vue';
import EmptyState from '@/components/calling/EmptyState.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import SectionTabs from '@/components/calling/SectionTabs.vue';
import SelectField from '@/components/calling/SelectField.vue';
import StatCard from '@/components/calling/StatCard.vue';
import Toggle from '@/components/calling/Toggle.vue';
import { useCallingNav } from '@/composables/useCallingNav';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Platform', href: '/admin/numbers' }] },
});

type Report = {
    tiles: {
        calls: number;
        answered: number;
        answer_rate: number;
        minutes: number;
        average_seconds: number;
        cost_cents: number;
        open_failures: number;
    };
    daily: { days: string[]; calls: number[]; answered: number[] };
    results: Record<string, number>;
    countries: {
        country: string;
        calls: number;
        answered: number;
        answer_rate: number;
    }[];
    services: {
        voice: string;
        carrier: string;
        calls: number;
        answer_rate: number;
        minutes: number;
        cost_cents: number;
    }[];
};

const props = defineProps<{
    filters: { workspace: number | null; days: number; tests: boolean };
    workspaces: { id: number; name: string }[];
    report: Report;
}>();

const { adminTabs } = useCallingNav();

const go = (changes: Record<string, unknown>) => {
    const next = { ...props.filters, ...changes };
    router.get(
        '/admin/analysis',
        {
            workspace: next.workspace || undefined,
            days: next.days,
            tests: next.tests ? 1 : undefined,
        },
        { preserveScroll: true, preserveState: true, replace: true },
    );
};

const money = (cents: number) => `$${(cents / 100).toFixed(2)}`;
const talk = (seconds: number) =>
    seconds
        ? `${Math.floor(seconds / 60)}m ${String(seconds % 60).padStart(2, '0')}s`
        : '–';

const names: Record<string, string> = {
    retell: 'Retell',
    elevenlabs: 'ElevenLabs',
    signalwire: 'SignalWire',
    africastalking: "Africa's Talking",
    fake: 'Practice mode',
    none: 'Not placed',
};
const name = (key: string) => names[key] ?? key;
const service = (s: { voice: string; carrier: string }) =>
    s.voice === 'none' && s.carrier === 'none'
        ? 'Never reached a service'
        : `${name(s.voice)} · ${name(s.carrier)}`;

const results: Record<string, { label: string; color: string }> = {
    interested: { label: 'Interested', color: 'bg-emerald-500' },
    appointment_booked: { label: 'Booked', color: 'bg-teal-500' },
    callback_requested: { label: 'Call back', color: 'bg-sky-500' },
    not_interested: { label: 'Not interested', color: 'bg-slate-400' },
    hung_up: { label: 'Hung up early', color: 'bg-orange-400' },
    no_answer: { label: 'No answer', color: 'bg-amber-400' },
    voicemail: { label: 'Voicemail', color: 'bg-amber-300' },
    wrong_number: { label: 'Wrong number', color: 'bg-orange-400' },
    opted_out: { label: 'Asked to stop', color: 'bg-rose-400' },
    failed: { label: 'Failed', color: 'bg-red-500' },
    answered: { label: 'Answered', color: 'bg-emerald-400' },
    not_yet_known: { label: 'Not known yet', color: 'bg-slate-300' },
};
const segments = computed(() =>
    Object.entries(props.report.results).map(([key, value]) => ({
        label: results[key]?.label ?? key,
        value,
        color: results[key]?.color ?? 'bg-slate-300',
    })),
);

const busiestCountry = computed(() =>
    Math.max(...props.report.countries.map((c) => c.calls), 1),
);
</script>

<template>
    <Head title="Platform analysis" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader
            title="Platform"
            description="How the platform's calls are going over time."
        />
        <div><SectionTabs :tabs="adminTabs" /></div>

        <div class="grid gap-3 surface p-4 sm:grid-cols-2 lg:grid-cols-4">
            <SelectField
                :model-value="String(filters.workspace ?? 'all')"
                :options="[
                    { value: 'all', label: 'All workspaces' },
                    ...workspaces.map((w) => ({
                        value: String(w.id),
                        label: w.name,
                    })),
                ]"
                @update:model-value="
                    (value) => go({ workspace: value === 'all' ? null : value })
                "
            />
            <SelectField
                :model-value="String(filters.days)"
                :options="[
                    { value: '7', label: 'Last 7 days' },
                    { value: '30', label: 'Last 30 days' },
                    { value: '90', label: 'Last 90 days' },
                ]"
                @update:model-value="(value) => go({ days: Number(value) })"
            />
            <label class="flex items-center gap-2 text-sm lg:col-span-2">
                <Toggle
                    :model-value="filters.tests"
                    aria-label="Include test calls"
                    @update:model-value="(value) => go({ tests: !!value })"
                />
                Include test calls
            </label>
        </div>

        <EmptyState
            v-if="!report.tiles.calls"
            title="No calls in this period"
            description="Calls will appear here as soon as people start using the platform. Try a longer period, or include test calls."
        />

        <template v-else>
            <section
                class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6"
            >
                <StatCard
                    :icon="PhoneCall"
                    label="Calls"
                    :value="report.tiles.calls"
                    tone="blue"
                    :index="0"
                />
                <StatCard
                    :icon="PhoneIncoming"
                    label="Answered"
                    :value="`${report.tiles.answer_rate}%`"
                    :hint="`${report.tiles.answered} calls`"
                    tone="emerald"
                    :index="1"
                />
                <StatCard
                    :icon="Clock"
                    label="Minutes"
                    :value="report.tiles.minutes"
                    tone="violet"
                    :index="2"
                />
                <StatCard
                    :icon="Timer"
                    label="Average talk time"
                    :value="talk(report.tiles.average_seconds)"
                    tone="violet"
                    :index="3"
                />
                <StatCard
                    :icon="DollarSign"
                    label="Cost from services"
                    :value="money(report.tiles.cost_cents)"
                    tone="amber"
                    :index="4"
                />
                <Link href="/admin/errors" class="contents">
                    <StatCard
                        :icon="TriangleAlert"
                        label="Open errors"
                        :value="report.tiles.open_failures"
                        :tone="report.tiles.open_failures ? 'amber' : 'emerald'"
                        :index="5"
                    />
                </Link>
            </section>

            <section class="grid gap-4 lg:grid-cols-2">
                <div class="surface p-5">
                    <h2 class="font-semibold">Calls each day</h2>
                    <LineChart
                        class="mt-4"
                        :labels="report.daily.days"
                        :values="report.daily.calls"
                        unit="calls"
                    />
                </div>
                <div class="surface p-5">
                    <h2 class="font-semibold">Answered each day</h2>
                    <LineChart
                        class="mt-4"
                        color="var(--chart-2)"
                        :labels="report.daily.days"
                        :values="report.daily.answered"
                        unit="answered"
                    />
                </div>
            </section>

            <section class="surface p-5">
                <h2 class="font-semibold">How calls ended</h2>
                <SegmentBar class="mt-4" :segments="segments" />
            </section>

            <section class="grid gap-4 xl:grid-cols-2">
                <div class="surface p-5">
                    <h2 class="font-semibold">Where people were called</h2>
                    <ul class="mt-4 grid gap-3">
                        <li v-for="c in report.countries" :key="c.country">
                            <div
                                class="mb-1 flex items-baseline justify-between text-sm"
                            >
                                <span class="font-medium">{{ c.country }}</span>
                                <span class="text-muted-foreground tabular-nums"
                                    >{{ c.calls }} calls · {{ c.answer_rate }}%
                                    answered</span
                                >
                            </div>
                            <div
                                class="h-2 overflow-hidden rounded-full bg-muted"
                            >
                                <div
                                    class="h-full rounded-full bg-primary/70"
                                    :style="{
                                        width: `${(c.calls / busiestCountry) * 100}%`,
                                    }"
                                />
                            </div>
                        </li>
                    </ul>
                </div>

                <div class="overflow-hidden surface">
                    <div class="p-5 pb-3">
                        <h2 class="font-semibold">
                            Which services carried them
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            Only you see these names. Use them to spot a service
                            that is answering less or costing more.
                        </p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[420px] text-sm">
                            <thead>
                                <tr
                                    class="bg-muted/50 text-left text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                                >
                                    <th class="px-5 py-2.5">Voice · Carrier</th>
                                    <th class="px-3 py-2.5 text-right">
                                        Calls
                                    </th>
                                    <th class="px-3 py-2.5 text-right">
                                        Answered
                                    </th>
                                    <th class="px-5 py-2.5 text-right">Cost</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <tr
                                    v-for="s in report.services"
                                    :key="s.voice + s.carrier"
                                >
                                    <td class="px-5 py-3 font-medium">
                                        {{ service(s) }}
                                    </td>
                                    <td
                                        class="px-3 py-3 text-right tabular-nums"
                                    >
                                        {{ s.calls }}
                                    </td>
                                    <td
                                        class="px-3 py-3 text-right tabular-nums"
                                    >
                                        {{ s.answer_rate }}%
                                    </td>
                                    <td
                                        class="px-5 py-3 text-right tabular-nums"
                                    >
                                        {{ money(s.cost_cents) }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
        </template>
    </div>
</template>
