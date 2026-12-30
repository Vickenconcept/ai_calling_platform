<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    Activity,
    ArrowRight,
    Bot,
    CalendarCheck,
    Check,
    ChevronRight,
    Headphones,
    Megaphone,
    PhoneCall,
    PhoneIncoming,
    PhoneMissed,
    Star,
    UserPlus,
    UserX,
    Voicemail,
    Wallet,
    BarChart3,
    Headset,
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
import { faces } from '@/lib/faces';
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
    waiting: {
        count: number;
        calls: {
            id: number;
            name: string;
            why: string;
            urgent: boolean;
            at: string | null;
        }[];
    };
    balanceCents: number;
    onSharedLine: boolean;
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

const money = (cents: number) =>
    `${cents < 0 ? '-' : ''}$${(Math.abs(cents) / 100).toFixed(2)}`;
const lastDays = (values: number[], days: number) => values.slice(-days);
const sum = (values: number[]) => values.reduce((a, b) => a + b, 0);

/** This week against the one before. Nothing is shown when both were quiet. */
const change = (values: number[]) => {
    const now = sum(values.slice(-7));
    const before = sum(values.slice(-14, -7));

    return now || before ? now - before : null;
};

const hour = new Date().getHours();
const greeting =
    hour < 12 ? 'Good morning' : hour < 17 ? 'Good afternoon' : 'Good evening';
const today = new Date().toLocaleDateString('en-GB', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
});

// Each has its own colour, and the two about people show some.
const shortcuts = [
    {
        title: 'New agent',
        text: 'Give a voice a job',
        icon: Bot,
        tone: 'bg-blue-600',
        people: [faces.ada],
        href: '/calling/agents?new=1',
    },
    {
        title: 'Add contacts',
        text: 'Upload or type your list',
        icon: UserPlus,
        tone: 'bg-emerald-600',
        people: [faces.tunde, faces.funmi, faces.emeka],
        href: '/calling/contacts',
    },
    {
        title: 'Start a campaign',
        text: 'Call everyone on a list',
        icon: Megaphone,
        tone: 'bg-amber-500',
        people: [],
        href: '/calling/campaigns',
    },
    {
        title: 'Ask your calls',
        text: 'Command Center',
        icon: Headset,
        tone: 'bg-violet-600',
        people: [],
        href: '/calling/insights',
    },
];

/** A colour that stays with a name, for the circle that stands in for a photo. */
const avatarTones = [
    'bg-blue-600',
    'bg-emerald-600',
    'bg-violet-600',
    'bg-rose-500',
    'bg-amber-600',
    'bg-cyan-700',
];
const avatarTone = (name: string) =>
    avatarTones[
        [...name].reduce(
            (n, letter) => (n * 31 + letter.charCodeAt(0)) % 9973,
            0,
        ) % avatarTones.length
    ];
/** Empty for a bare phone number, which gets an icon instead. */
const initials = (name: string) =>
    name
        .split(/\s+/)
        .filter((word) => /^\p{L}/u.test(word))
        .slice(0, 2)
        .map((word) => word[0].toUpperCase())
        .join('');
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

    if (['no_answer', 'voicemail', 'hung_up'].includes(result)) {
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
    if (result === 'hung_up') {
        return 'Hung up early';
    }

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

    <div class="mx-auto flex w-full max-w-[1500px] flex-col gap-5 p-4 md:p-6">
        <header class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight sm:text-3xl">
                    {{ greeting }}, {{ firstName }}
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ today }}
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button variant="outline" as-child class="bg-card"
                    ><Link :href="teamUrl('/calling/live')"
                        ><span
                            class="size-2 rounded-full"
                            :class="
                                stats.live
                                    ? 'animate-live bg-emerald-500'
                                    : 'bg-muted-foreground/40'
                            "
                        />{{ stats.live }} live</Link
                    ></Button
                >
                <Button variant="outline" as-child class="bg-card"
                    ><Link :href="teamUrl('/calling/agents?test=1')"
                        ><Headphones />Test call</Link
                    ></Button
                >
                <Button as-child
                    ><Link :href="teamUrl('/calling/campaigns')"
                        ><Megaphone />New campaign</Link
                    ></Button
                >
            </div>
        </header>

        <AccountNotices :on-shared-line="onSharedLine" />

        <!-- One slim row, so the numbers stay on screen while there is setup left. -->
        <section
            v-if="nextStep"
            aria-label="Get started"
            class="flex animate-rise flex-col gap-2 surface p-2 lg:flex-row lg:items-center"
        >
            <div class="shrink-0 px-3 py-1 lg:w-40">
                <p class="text-sm font-semibold">Get started</p>
                <div class="mt-1.5 flex gap-1" aria-hidden="true">
                    <span
                        v-for="s in steps"
                        :key="s.title"
                        class="h-1 flex-1 rounded-full"
                        :class="s.done ? 'bg-emerald-500' : 'bg-muted'"
                    />
                </div>
                <p class="sr-only">
                    {{ steps.filter((s) => s.done).length }} of
                    {{ steps.length }} done
                </p>
            </div>
            <ol class="grid flex-1 gap-2 sm:grid-cols-2 xl:flex">
                <li
                    v-for="(s, i) in steps"
                    :key="s.title"
                    class="flex xl:flex-1"
                >
                    <Link
                        :href="s.href"
                        :title="s.done ? 'Done' : s.text"
                        class="group flex min-w-0 flex-1 items-center gap-3 rounded-xl border px-3 py-2 transition-colors"
                        :class="
                            s === nextStep
                                ? 'border-primary/40 bg-primary/5 hover:bg-primary/10'
                                : 'border-transparent hover:bg-muted'
                        "
                    >
                        <span
                            class="grid size-8 shrink-0 place-items-center rounded-lg"
                            :class="
                                s.done
                                    ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-300'
                                    : s === nextStep
                                      ? 'bg-primary text-primary-foreground'
                                      : 'bg-primary/10 text-primary'
                            "
                        >
                            <Check v-if="s.done" class="size-4" />
                            <component :is="s.icon" v-else class="size-4" />
                        </span>
                        <span
                            class="min-w-0 flex-1 truncate text-sm font-medium"
                            :class="s.done && 'text-muted-foreground'"
                            ><span class="sr-only">Step {{ i + 1 }}: </span
                            >{{ s.title }}</span
                        >
                        <ArrowRight
                            v-if="s === nextStep"
                            class="size-4 shrink-0 text-primary transition-transform group-hover:translate-x-0.5"
                        />
                    </Link>
                </li>
            </ol>
        </section>

        <section
            v-if="waiting.count"
            aria-label="Waiting for a person"
            class="animate-rise surface p-4 sm:p-5"
        >
            <div class="flex items-center justify-between gap-3">
                <h2 class="font-semibold">
                    {{ waiting.count }}
                    {{ waiting.count === 1 ? 'person needs' : 'people need' }}
                    you
                </h2>
                <Link
                    :href="teamUrl('/calling/calls?show=waiting')"
                    class="text-sm text-primary hover:underline"
                    >See all</Link
                >
            </div>
            <ul class="mt-2 divide-y">
                <li v-for="w in waiting.calls" :key="w.id">
                    <Link
                        :href="teamUrl(`/calling/calls/${w.id}`)"
                        class="flex items-center gap-3 py-2.5 hover:text-primary"
                    >
                        <span class="min-w-0 flex-1">
                            <span class="font-medium">{{ w.name }}</span>
                            <span
                                v-if="w.urgent"
                                class="ml-2 rounded-full bg-rose-600 px-2 py-0.5 text-xs text-white"
                                >Urgent</span
                            >
                            <span
                                class="block truncate text-sm text-muted-foreground"
                                >{{ w.why }}</span
                            >
                        </span>
                        <ArrowRight
                            class="size-4 shrink-0 text-muted-foreground"
                        />
                    </Link>
                </li>
            </ul>
        </section>

        <section>
            <h2 class="mb-2 text-sm font-medium text-muted-foreground">
                Last 7 days
            </h2>
            <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
                <StatCard
                    :index="0"
                    :icon="PhoneCall"
                    label="Calls"
                    :value="stats.calls_7d"
                    :delta="change(chart.calls)"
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
                    :delta="change(chart.answered)"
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
                    :delta="change(chart.interested)"
                    hint="Leads, callbacks, bookings"
                >
                    <SegmentBar :segments="results" />
                </StatCard>
                <StatCard
                    :index="3"
                    tone="amber"
                    :icon="Wallet"
                    label="Balance"
                    :value="money(balanceCents)"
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

        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_23rem]">
            <div class="flex min-w-0 flex-col gap-6">
                <section class="surface p-5 sm:p-6">
                    <div
                        class="flex flex-wrap items-center justify-between gap-3"
                    >
                        <h2
                            class="flex items-center gap-2.5 text-lg font-semibold"
                        >
                            <span
                                class="grid size-9 place-items-center rounded-xl bg-primary/10 text-primary"
                                ><BarChart3 class="size-4" /></span
                            >Overview
                        </h2>
                        <div class="flex flex-wrap items-center gap-2">
                            <div class="flex rounded-full bg-muted p-1 text-xs">
                                <button
                                    v-for="s in series"
                                    :key="s.key"
                                    type="button"
                                    class="rounded-full px-3.5 py-1.5 font-semibold transition"
                                    :class="
                                        activeSeries === s.key
                                            ? 'bg-primary text-primary-foreground shadow-sm'
                                            : 'text-muted-foreground hover:text-foreground'
                                    "
                                    @click="activeSeries = s.key"
                                >
                                    {{ s.label }}
                                </button>
                            </div>
                            <div class="flex rounded-full bg-muted p-1 text-xs">
                                <button
                                    v-for="range in ranges"
                                    :key="range"
                                    type="button"
                                    class="rounded-full px-3 py-1.5 font-semibold transition"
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
                    </div>
                    <div class="mt-5 flex items-baseline gap-2">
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
                        class="mt-5"
                        :labels="chart.days.slice(-activeRange)"
                        :values="values"
                        :color="current.color"
                        :unit="current.unit"
                    />
                </section>

                <section class="grid gap-3 sm:grid-cols-2 sm:gap-4">
                    <Link
                        v-for="a in shortcuts"
                        :key="a.title"
                        :href="teamUrl(a.href)"
                        class="group flex items-center gap-4 surface surface-hover p-4"
                    >
                        <span
                            class="flex w-[4.5rem] shrink-0 items-center justify-center"
                        >
                            <span v-if="a.people.length === 1" class="relative">
                                <img
                                    :src="a.people[0]"
                                    alt=""
                                    class="size-12 rounded-full bg-muted object-cover"
                                />
                                <span
                                    class="absolute -right-1 -bottom-1 grid size-6 place-items-center rounded-full text-white ring-2 ring-card"
                                    :class="a.tone"
                                    ><component :is="a.icon" class="size-3.5"
                                /></span>
                            </span>
                            <span
                                v-else-if="a.people.length"
                                class="flex -space-x-3"
                            >
                                <img
                                    v-for="face in a.people"
                                    :key="face"
                                    :src="face"
                                    alt=""
                                    class="size-8 rounded-full bg-muted object-cover ring-2 ring-card"
                                />
                            </span>
                            <span
                                v-else
                                class="grid size-12 place-items-center rounded-2xl text-white transition-transform group-hover:scale-105"
                                :class="a.tone"
                                ><component :is="a.icon" class="size-5"
                            /></span>
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block font-semibold">{{
                                a.title
                            }}</span>
                            <span
                                class="block truncate text-sm text-muted-foreground"
                                >{{ a.text }}</span
                            >
                        </span>
                        <ChevronRight
                            class="size-4 text-muted-foreground transition group-hover:translate-x-1 group-hover:text-primary"
                        />
                    </Link>
                </section>
            </div>

            <section
                class="min-w-0 self-start surface p-5 sm:p-6 xl:self-stretch"
            >
                <div class="flex items-center justify-between">
                    <h2 class="flex items-center gap-2.5 text-lg font-semibold">
                        <span
                            class="grid size-9 place-items-center rounded-xl bg-primary/10 text-primary"
                            ><Activity class="size-4" /></span
                        >Latest calls
                    </h2>
                    <Link
                        :href="teamUrl('/calling/live')"
                        class="text-sm font-semibold text-primary hover:underline"
                        >All calls</Link
                    >
                </div>
                <ul v-if="activity.length" class="mt-4 flex flex-col gap-1">
                    <li v-for="a in activity" :key="a.id">
                        <Link
                            :href="teamUrl(`/calling/calls/${a.id}`)"
                            class="-mx-2 flex items-center gap-3 rounded-xl px-2 py-2.5 transition hover:bg-muted"
                        >
                            <span class="relative shrink-0">
                                <span
                                    class="grid size-10 place-items-center rounded-full text-sm font-semibold text-white"
                                    :class="
                                        a.test
                                            ? 'bg-slate-500'
                                            : avatarTone(a.name)
                                    "
                                >
                                    <Headphones v-if="a.test" class="size-4" />
                                    <template v-else-if="initials(a.name)">{{
                                        initials(a.name)
                                    }}</template>
                                    <PhoneCall v-else class="size-4" />
                                </span>
                                <span
                                    class="absolute -right-1 -bottom-1 rounded-full bg-card p-0.5"
                                >
                                    <span
                                        class="grid size-4 place-items-center rounded-full"
                                        :class="meta(a.result).tone"
                                    >
                                        <component
                                            :is="meta(a.result).icon"
                                            class="size-2.5"
                                        />
                                    </span>
                                </span>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span
                                    class="block truncate text-sm font-semibold"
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
                <div v-else class="mt-8 flex flex-col items-center gap-3 py-6">
                    <span
                        class="grid size-16 place-items-center rounded-full bg-primary/10 text-primary ring-8 ring-primary/5"
                        ><PhoneCall class="size-6"
                    /></span>
                    <p class="font-semibold">No calls yet</p>
                    <p
                        class="max-w-60 text-center text-sm text-muted-foreground"
                    >
                        Your calls show up here after the first one.
                    </p>
                    <Button
                        variant="outline"
                        size="sm"
                        as-child
                        class="rounded-full"
                        ><Link :href="teamUrl('/calling/agents?test=1')"
                            ><Headphones />Make a test call</Link
                        ></Button
                    >
                </div>
            </section>
        </div>
    </div>
</template>
