<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    Activity,
    ArrowUpRight,
    Bot,
    CalendarCheck,
    Check,
    Headphones,
    Megaphone,
    PhoneCall,
    PhoneIncoming,
    PhoneMissed,
    Sparkles,
    Star,
    UserX,
    Voicemail,
    Wallet,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import AccountNotices from '@/components/calling/AccountNotices.vue';
import GaugeArc from '@/components/calling/charts/GaugeArc.vue';
import LineChart from '@/components/calling/charts/LineChart.vue';
import MiniBars from '@/components/calling/charts/MiniBars.vue';
import SegmentBar from '@/components/calling/charts/SegmentBar.vue';
import StatCard from '@/components/calling/StatCard.vue';
import PendingInvitationsModal from '@/components/PendingInvitationsModal.vue';
import { Button } from '@/components/ui/button';
import { useTeamUrl } from '@/composables/useTeamUrl';
import { dashboard } from '@/routes';
import type { DashboardInvitation, Team } from '@/types';

const props = defineProps<{
    pendingInvitations?: DashboardInvitation[];
    stats: {
        calls_7d: number;
        answered_7d: number;
        interested_7d: number;
        opt_outs_7d: number;
        live: number;
    };
    setup: {
        agents: number;
        numbers: number;
        contacts: number;
        campaigns_running: number;
        tested: boolean;
    };
    chart: {
        days: string[];
        calls: number[];
        answered: number[];
        interested: number[];
    };
    activity: {
        id: number;
        name: string;
        result: string;
        test: boolean;
        at: string | null;
    }[];
    balanceCents: number;
    trial: {
        active: boolean;
        days_left: number;
        minutes_used: number;
        minutes_limit: number;
    } | null;
    sharedNumber: string | null;
}>();

defineOptions({
    layout: (props: { currentTeam?: Team | null }) => ({
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: props.currentTeam
                    ? dashboard(props.currentTeam.slug)
                    : '/',
            },
        ],
    }),
});

const page = usePage();
const { teamUrl } = useTeamUrl();
const firstName = computed(
    () => String(page.props.auth.user?.name ?? '').split(' ')[0],
);

// A number is only a step for an account that may get one and has nothing to call from.
const steps = computed(() => [
    ...(props.setup.numbers || !page.props.auth.ownNumbers
        ? []
        : [
              {
                  title: 'Get a phone number',
                  text: 'The line your agent calls from.',
                  icon: PhoneCall,
                  done: false,
                  href: teamUrl('/calling/numbers?get=1'),
              },
          ]),
    {
        title: 'Create your agent',
        text: 'Say what it sells and how it should talk.',
        icon: Bot,
        done: props.setup.agents > 0,
        href: teamUrl('/calling/agents?new=1'),
    },
    {
        title: 'Hear it on your phone',
        text: 'A test call rings only your own number.',
        icon: Headphones,
        done: props.setup.tested,
        href: teamUrl('/calling/agents?test=1'),
    },
    {
        title: 'Call your contacts',
        text: 'Add contacts and start a campaign.',
        icon: Megaphone,
        done: props.setup.campaigns_running > 0,
        href: teamUrl('/calling/campaigns'),
    },
]);
const nextStep = computed(() => steps.value.find((s) => !s.done));

const lastDays = (values: number[], days: number) => values.slice(-days);
const sum = (values: number[]) => values.reduce((a, b) => a + b, 0);
const answerRate = computed(() =>
    props.stats.calls_7d ? props.stats.answered_7d / props.stats.calls_7d : 0,
);
const results = computed(() => [
    {
        label: 'Interested',
        value: props.stats.interested_7d,
        color: 'bg-emerald-500',
    },
    {
        label: 'Other answers',
        value: Math.max(
            0,
            props.stats.answered_7d -
                props.stats.interested_7d -
                props.stats.opt_outs_7d,
        ),
        color: 'bg-sky-500',
    },
    { label: 'Opt-outs', value: props.stats.opt_outs_7d, color: 'bg-rose-400' },
]);

const series = [
    { key: 'calls', label: 'Calls', unit: 'calls', color: 'var(--chart-1)' },
    {
        key: 'answered',
        label: 'Answered',
        unit: 'answered',
        color: 'var(--chart-2)',
    },
] as const;
const ranges = [7, 14, 30];
const activeSeries = ref<'calls' | 'answered'>('calls');
const activeRange = ref(14);
const current = computed(() =>
    series.find((s) => s.key === activeSeries.value)!,
);
const values = computed(() =>
    lastDays(props.chart[activeSeries.value], activeRange.value),
);

const tones = {
    good: 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-300',
    info: 'bg-sky-500/15 text-sky-600 dark:text-sky-300',
    quiet: 'bg-amber-500/15 text-amber-600 dark:text-amber-300',
    bad: 'bg-rose-500/15 text-rose-600 dark:text-rose-300',
};
const meta = (result: string) => {
    if (result === 'interested' || result === 'appointment_booked') {
        return {
            icon: result === 'interested' ? Star : CalendarCheck,
            tone: tones.good,
        };
    }

    if (result === 'no_answer' || result === 'voicemail') {
        return {
            icon: result === 'voicemail' ? Voicemail : PhoneMissed,
            tone: tones.quiet,
        };
    }

    if (['failed', 'opted_out', 'wrong_number', 'cancelled'].includes(result)) {
        return { icon: UserX, tone: tones.bad };
    }

    return { icon: PhoneIncoming, tone: tones.info };
};
const words = (result: string) => {
    const text = result.replaceAll('_', ' ');

    return text.charAt(0).toUpperCase() + text.slice(1);
};
const when = (iso: string | null) =>
    iso
        ? new Date(iso).toLocaleDateString('en', {
              month: 'short',
              day: 'numeric',
          })
        : '';
</script>

<template>
    <Head title="Dashboard" />
    <PendingInvitationsModal
        v-if="pendingInvitations && pendingInvitations.length > 0"
        :invitations="pendingInvitations"
    />

    <div
        class="mx-auto grid w-full max-w-[1500px] gap-6 p-4 md:p-6 xl:grid-cols-[minmax(0,1fr)_22rem]"
    >
        <div class="flex min-w-0 flex-col gap-8">
            <AccountNotices :trial="trial" :shared-number="sharedNumber" />

            <section
                class="relative animate-rise overflow-hidden rounded-3xl border bg-gradient-to-br from-sky-500/15 via-indigo-500/10 to-violet-500/15 p-6 sm:p-8"
            >
                <div
                    class="pointer-events-none absolute -top-16 -right-10 size-56 animate-orb rounded-full bg-primary/25 blur-3xl"
                />
                <p
                    class="relative mb-3 inline-flex items-center gap-1.5 rounded-full bg-card/70 px-3 py-1 text-xs font-semibold tracking-wide text-primary uppercase"
                >
                    <Sparkles class="size-3.5" />AI calling
                </p>
                <h1
                    class="relative text-2xl font-semibold tracking-tight sm:text-4xl"
                >
                    Welcome back, {{ firstName }}
                </h1>
                <p class="relative mt-2 max-w-xl text-muted-foreground">
                    {{
                        nextStep
                            ? `Next: ${nextStep.title.toLowerCase()}.`
                            : 'You are set up. Your agent is calling for you.'
                    }}
                </p>
                <div class="relative mt-5 flex flex-wrap gap-2">
                    <Button as-child class="rounded-full"
                        ><Link
                            :href="
                                nextStep
                                    ? nextStep.href
                                    : teamUrl('/calling/campaigns')
                            "
                            ><component
                                :is="nextStep ? nextStep.icon : Megaphone"
                            />{{
                                nextStep ? nextStep.title : 'New campaign'
                            }}</Link
                        ></Button
                    >
                    <Button variant="outline" as-child class="rounded-full"
                        ><Link :href="teamUrl('/calling/live')"
                            ><span
                                class="size-2 rounded-full"
                                :class="
                                    stats.live
                                        ? 'animate-live bg-emerald-500'
                                        : 'bg-muted-foreground/40'
                                "
                            />{{ stats.live }} live now</Link
                        ></Button
                    >
                </div>
            </section>

            <section v-if="nextStep">
                <h2 class="mb-4 text-lg font-semibold tracking-tight">
                    Get started
                </h2>
                <div
                    class="grid gap-3 sm:grid-cols-2 sm:gap-4"
                    :class="
                        steps.length > 3 ? 'lg:grid-cols-4' : 'lg:grid-cols-3'
                    "
                >
                    <Link
                        v-for="(s, i) in steps"
                        :key="s.title"
                        :href="s.href"
                        class="group relative flex surface-hover animate-rise gap-4 surface p-4 sm:flex-col sm:gap-3 sm:p-5"
                        :style="{ '--i': i }"
                    >
                        <div class="flex items-start justify-between">
                            <span
                                class="grid size-10 place-items-center rounded-xl"
                                :class="
                                    s.done
                                        ? 'bg-emerald-500 text-white'
                                        : 'bg-primary/10 text-primary'
                                "
                            >
                                <Check v-if="s.done" class="size-5" />
                                <component :is="s.icon" v-else class="size-5" />
                            </span>
                            <span
                                class="hidden text-xs font-semibold tracking-widest text-muted-foreground/70 sm:block"
                                >0{{ i + 1 }}</span
                            >
                        </div>
                        <div class="min-w-0">
                            <h3 class="font-semibold">{{ s.title }}</h3>
                            <p class="mt-1 text-sm text-muted-foreground">
                                {{ s.done ? 'Done' : s.text }}
                            </p>
                        </div>
                        <ArrowUpRight
                            class="absolute right-3 bottom-3 size-4 text-muted-foreground opacity-0 transition group-hover:opacity-100"
                        />
                    </Link>
                </div>
            </section>

            <section>
                <h2 class="mb-4 text-lg font-semibold tracking-tight">
                    Last 7 days
                </h2>
                <div class="grid grid-cols-2 gap-3 sm:gap-4 2xl:grid-cols-4">
                    <StatCard
                        :index="0"
                        :icon="PhoneCall"
                        label="Calls"
                        :value="stats.calls_7d"
                        hint="Calls placed"
                    >
                        <MiniBars :values="lastDays(chart.calls, 14)" />
                    </StatCard>
                    <StatCard
                        :index="1"
                        tone="emerald"
                        :icon="PhoneIncoming"
                        label="Answered"
                        :value="stats.answered_7d"
                        hint="Share of calls answered"
                    >
                        <GaugeArc :value="answerRate" />
                    </StatCard>
                    <StatCard
                        :index="2"
                        tone="violet"
                        :icon="Star"
                        label="Interested"
                        :value="stats.interested_7d"
                        hint="Leads, callbacks, bookings"
                    >
                        <SegmentBar :segments="results" />
                    </StatCard>
                    <StatCard
                        :index="3"
                        tone="amber"
                        :icon="Wallet"
                        label="Balance"
                        :value="`$${(balanceCents / 100).toFixed(2)}`"
                        hint="Billed per started minute"
                    >
                        <Button
                            variant="outline"
                            size="sm"
                            as-child
                            class="rounded-full"
                            ><Link :href="teamUrl('/calling/billing')"
                                >Billing</Link
                            ></Button
                        >
                    </StatCard>
                </div>
            </section>
        </div>

        <aside class="flex min-w-0 flex-col gap-6">
            <section class="surface p-5">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-lg font-semibold tracking-tight">
                        Overview
                    </h2>
                    <div class="flex rounded-full bg-muted p-0.5 text-xs">
                        <button
                            v-for="range in ranges"
                            :key="range"
                            type="button"
                            class="rounded-full px-2.5 py-1 font-medium transition"
                            :class="
                                activeRange === range
                                    ? 'bg-card text-foreground shadow-sm'
                                    : 'text-muted-foreground hover:text-foreground'
                            "
                            @click="activeRange = range"
                        >
                            {{ range }}d
                        </button>
                    </div>
                </div>
                <div class="mt-4 flex gap-1 border-b">
                    <button
                        v-for="s in series"
                        :key="s.key"
                        type="button"
                        class="-mb-px border-b-2 px-3 pb-2 text-sm font-medium transition"
                        :class="
                            activeSeries === s.key
                                ? 'border-primary text-foreground'
                                : 'border-transparent text-muted-foreground hover:text-foreground'
                        "
                        @click="activeSeries = s.key"
                    >
                        {{ s.label }}
                    </button>
                </div>
                <div class="mt-4 flex items-baseline gap-2">
                    <span
                        class="text-3xl font-semibold tracking-tight tabular-nums"
                        >{{ sum(values) }}</span
                    >
                    <span class="text-sm text-muted-foreground"
                        >{{ current.unit }} in the last
                        {{ activeRange }} days</span
                    >
                </div>
                <LineChart
                    class="mt-4"
                    :labels="chart.days.slice(-activeRange)"
                    :values="values"
                    :color="current.color"
                    :unit="current.unit"
                />
            </section>

            <section class="surface p-5">
                <div class="flex items-center justify-between">
                    <h2 class="text-lg font-semibold tracking-tight">
                        Activity log
                    </h2>
                    <Activity class="size-4 text-muted-foreground" />
                </div>
                <ul v-if="activity.length" class="mt-4 flex flex-col gap-4">
                    <li v-for="a in activity" :key="a.id">
                        <Link
                            :href="teamUrl(`/calling/calls/${a.id}`)"
                            class="flex items-center gap-3"
                        >
                            <span
                                class="grid size-9 shrink-0 place-items-center rounded-xl"
                                :class="meta(a.result).tone"
                            >
                                <component
                                    :is="meta(a.result).icon"
                                    class="size-4"
                                />
                            </span>
                            <span class="min-w-0 flex-1">
                                <span
                                    class="block truncate text-sm font-medium"
                                    >{{ a.name }}</span
                                >
                                <span
                                    class="block truncate text-xs text-muted-foreground"
                                    >{{ words(a.result) }}</span
                                >
                            </span>
                            <span
                                class="shrink-0 text-xs text-muted-foreground"
                                >{{ when(a.at) }}</span
                            >
                        </Link>
                    </li>
                </ul>
                <div v-else class="mt-4 flex flex-col items-center gap-2 py-4">
                    <span
                        class="grid size-12 place-items-center rounded-2xl bg-primary/10 text-primary"
                        ><PhoneCall class="size-5"
                    /></span>
                    <p class="text-center text-sm text-muted-foreground">
                        Your calls show up here after the first one.
                    </p>
                </div>
            </section>
        </aside>
    </div>
</template>
