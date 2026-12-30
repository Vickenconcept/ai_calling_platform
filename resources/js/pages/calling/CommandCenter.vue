<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    CalendarCheck,
    ChevronRight,
    Frown,
    LoaderCircle,
    MessageSquareWarning,
    PhoneCall,
    PhoneIncoming,
    Siren,
    ThumbsUp,
    TrendingDown,
    TrendingUp,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import AgentAvatar from '@/components/calling/AgentAvatar.vue';
import AppModal from '@/components/calling/AppModal.vue';
import LineChart from '@/components/calling/charts/LineChart.vue';
import MiniBars from '@/components/calling/charts/MiniBars.vue';
import SegmentBar from '@/components/calling/charts/SegmentBar.vue';
import EmptyState from '@/components/calling/EmptyState.vue';
import InsightChat from '@/components/calling/InsightChat.vue';
import type { Chat } from '@/components/calling/InsightChat.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import SelectField from '@/components/calling/SelectField.vue';
import StatCard from '@/components/calling/StatCard.vue';
import Toggle from '@/components/calling/Toggle.vue';
import { Button } from '@/components/ui/button';
import { useTeamUrl } from '@/composables/useTeamUrl';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Command Center', href: '#' }] },
});

type Period = {
    calls: number;
    answered: number;
    unhappy: number;
    complaints: number;
    appointments: number;
};
type Issue = {
    kind: 'complaint' | 'request' | 'unanswered';
    topic: string;
    status: 'open' | 'noted' | 'fixed';
    week: number;
    before: number;
    total: number;
    weeks: number[];
    since_marked: number | null;
    needs_attention: boolean;
    advice: string[] | null;
    advice_is_old: boolean;
    examples: { call_id: number; detail: string; quote: string }[];
};

const props = defineProps<{
    report: {
        week: Period;
        before: Period;
        chart: { days: string[]; calls: number[]; complaints: number[] };
        mood: { happy: number; neutral: number; unhappy: number };
        urgent: { id: number; who: string; why: string | null }[];
        issues: Issue[];
        attention: Issue[];
        praise: { topic: string; quote: string; call_id: number }[];
        hours: { hour: number; calls: number; rate: number }[];
    };
    withTests: boolean;
    reading: boolean;
    chat: Chat;
    agents: { id: number; name: string }[];
    /** Best first: how many answered calls went well, over the last 7 days. */
    agentResults: {
        id: string;
        name: string;
        successRate: number;
        calls: number;
    }[];
    weeklyReports: {
        id: number;
        week_start: string;
        data: {
            week: Period;
            before: Period;
            issues: {
                kind: Issue['kind'];
                topic: string;
                week: number;
                before: number;
            }[];
            fixed: { topic: string; since: number }[];
            advice: { topic: string; actions: string[] } | null;
        };
    }[];
}>();
const { teamUrl } = useTeamUrl();
const reportId = ref<number | null>(null);
const weekly = computed(
    () =>
        props.weeklyReports.find((r) => r.id === reportId.value) ??
        props.weeklyReports[0] ??
        null,
);
// One tile per figure, with how it moved from the week before. Fewer complaints is the good direction.
const reportTiles = computed(() => {
    const data = weekly.value?.data;

    if (!data) {
        return [];
    }

    return (
        [
            ['Calls', 'calls', true],
            ['Complaints', 'complaints', false],
            ['Appointments', 'appointments', true],
        ] as const
    ).map(([label, key, moreIsGood]) => {
        const now = data.week[key];
        const diff = now - data.before[key];

        return {
            label,
            now,
            change:
                diff === 0
                    ? 'Same as the week before'
                    : `${diff > 0 ? '↑' : '↓'} ${Math.abs(diff)} ${diff > 0 ? 'more' : 'fewer'} than the week before`,
            tone:
                diff === 0
                    ? 'text-muted-foreground'
                    : diff > 0 === moreIsGood
                      ? 'text-emerald-600 dark:text-emerald-400'
                      : 'text-amber-600 dark:text-amber-400',
        };
    });
});
const chatting = ref(false);

const kinds = {
    complaint: {
        label: 'Complaint',
        tone: 'bg-rose-500/15 text-rose-700 dark:text-rose-300',
        bar: 'bg-rose-500',
    },
    request: {
        label: 'Request',
        tone: 'bg-sky-500/15 text-sky-700 dark:text-sky-300',
        bar: 'bg-sky-500',
    },
    unanswered: {
        label: 'Unanswered question',
        tone: 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
        bar: 'bg-amber-500',
    },
};
const cards = [
    { key: 'calls', label: 'Calls', icon: PhoneCall, tone: 'blue' },
    {
        key: 'answered',
        label: 'Answered',
        icon: PhoneIncoming,
        tone: 'emerald',
    },
    {
        key: 'complaints',
        label: 'Complaints',
        icon: MessageSquareWarning,
        tone: 'amber',
    },
    { key: 'unhappy', label: 'Unhappy callers', icon: Frown, tone: 'violet' },
    {
        key: 'appointments',
        label: 'Appointments',
        icon: CalendarCheck,
        tone: 'emerald',
    },
] as const;
const compare = (key: keyof Period) => {
    const change = props.report.week[key] - props.report.before[key];

    return change === 0
        ? 'Same as the week before'
        : `${change > 0 ? '+' : ''}${change} on the week before`;
};

const empty = computed(
    () =>
        !props.report.chart.calls.some(Boolean) && !props.report.issues.length,
);
const filter = ref<'all' | Issue['kind']>('all');
const shown = computed(() =>
    props.report.issues.filter(
        (i) => filter.value === 'all' || i.kind === filter.value,
    ),
);
const count = (kind: 'all' | Issue['kind']) =>
    kind === 'all'
        ? props.report.issues.length
        : props.report.issues.filter((i) => i.kind === kind).length;
const filters = computed(() =>
    (['all', 'complaint', 'request', 'unanswered'] as const).map((key) => ({
        key,
        label: key === 'all' ? 'All' : kinds[key].label,
        count: count(key),
    })),
);
const filterNouns = {
    all: 'issues',
    complaint: 'complaints',
    request: 'requests',
    unanswered: 'unanswered questions',
};
/** The issue whose details are open in the pop-up. */
const openKey = ref<string | null>(null);
const selected = computed(
    () =>
        props.report.issues.find(
            (i) => `${i.kind}|${i.topic}` === openKey.value,
        ) ?? null,
);
const closeIssue = () => {
    openKey.value = null;
    teaching.value = null;
};

const setTests = (on: boolean) =>
    router.get(teamUrl('/calling/insights'), on ? { tests: 1 } : {}, {
        preserveScroll: true,
    });
const mark = (issue: Issue, status: Issue['status']) =>
    router.put(
        teamUrl('/calling/insights/issues'),
        { kind: issue.kind, topic: issue.topic, status },
        { preserveScroll: true },
    );
const asking = ref<string | null>(null);
const advise = (issue: Issue) => {
    asking.value = `${issue.kind}|${issue.topic}`;
    router.post(
        teamUrl('/calling/insights/advice'),
        { kind: issue.kind, topic: issue.topic },
        { preserveScroll: true, onFinish: () => (asking.value = null) },
    );
};
// Which issue the "teach" box is open for.
const teaching = ref<string | null>(null);
const lesson = useForm({ kind: '', topic: '', agent_id: 0, answer: '' });
const startTeaching = (issue: Issue) => {
    teaching.value = `${issue.kind}|${issue.topic}`;
    lesson.kind = issue.kind;
    lesson.topic = issue.topic;
    lesson.agent_id = props.agents[0].id;
    lesson.answer = '';
    lesson.clearErrors();
};
const teach = () =>
    lesson.post(teamUrl('/calling/insights/teach'), {
        preserveScroll: true,
        onSuccess: () => (teaching.value = null),
    });
const day = (date: string) =>
    new Date(date).toLocaleDateString(undefined, {
        day: 'numeric',
        month: 'long',
    });
const clock = (hour: number) => `${hour % 12 || 12} ${hour < 12 ? 'am' : 'pm'}`;
const trend = (i: Issue) => `${i.week} this week, ${i.before} the week before`;
</script>

<template>
    <Head title="Command Center" />
    <div class="flex flex-1 flex-col gap-6 p-4 sm:p-6">
        <PageHeader
            title="Command Center"
            description="What your calls are telling you, the last 7 days against the 7 before."
        >
            <label class="flex items-center gap-2 text-sm">
                <Toggle
                    :model-value="withTests"
                    @update:model-value="(v) => setTests(Boolean(v))"
                />
                Include test calls
            </label>
            <Button class="rounded-full pl-1.5" @click="chatting = true">
                <AgentAvatar template="receptionist" class="size-7 !ring-2" />
                Ask your calls
            </Button>
        </PageHeader>

        <p v-if="!reading" class="surface p-4 text-sm text-muted-foreground">
            New calls are not being read for complaints and requests. Check the
            switch under
            <Link
                :href="teamUrl('/calling/integrations')"
                class="font-medium text-primary underline underline-offset-4"
                >Settings</Link
            >.
        </p>

        <EmptyState
            v-if="empty"
            title="Nothing to report yet"
            description="Once your agent has spoken to people, their complaints, requests and questions show up here. To try it with your own test calls, switch on Include test calls."
        />

        <template v-else>
            <section
                v-if="report.urgent.length || report.attention.length"
                class="grid gap-3"
            >
                <h2 class="text-lg font-semibold">Needs your attention</h2>
                <Link
                    v-for="u in report.urgent"
                    :key="u.id"
                    :href="teamUrl(`/calling/calls/${u.id}`)"
                    class="flex animate-rise items-center gap-3 surface surface-hover p-4"
                >
                    <span
                        class="grid size-10 shrink-0 place-items-center rounded-xl bg-rose-500/15 text-rose-600 dark:text-rose-300"
                        ><Siren class="size-5"
                    /></span>
                    <span class="min-w-0">
                        <span class="block font-semibold"
                            >Act today: {{ u.who }}</span
                        >
                        <span class="block text-sm text-muted-foreground">{{
                            u.why ?? 'Open the call to see what was said.'
                        }}</span>
                    </span>
                </Link>
                <div class="grid gap-3 md:grid-cols-3">
                    <div
                        v-for="i in report.attention"
                        :key="`${i.kind}|${i.topic}`"
                        class="animate-rise surface p-4"
                    >
                        <p class="font-semibold capitalize">{{ i.topic }}</p>
                        <p class="mt-1 text-sm text-muted-foreground">
                            <template
                                v-if="i.status === 'fixed' && i.since_marked"
                                >It came back: {{ i.since_marked }} since you
                                marked it fixed.</template
                            >
                            <template v-else>{{ trend(i) }}.</template>
                        </p>
                    </div>
                </div>
            </section>

            <!-- Three then two until all five fit on one row, so no gap is left. -->
            <section
                class="grid grid-cols-2 gap-3 md:grid-cols-6 xl:grid-cols-5"
            >
                <StatCard
                    v-for="(c, n) in cards"
                    :key="c.key"
                    :class="[
                        n < 3 ? 'md:col-span-2' : 'md:col-span-3',
                        'xl:col-span-1',
                        n === 4 && 'max-md:col-span-2',
                    ]"
                    :icon="c.icon"
                    :tone="c.tone"
                    :index="n"
                    :label="c.label"
                    :value="report.week[c.key]"
                    :hint="compare(c.key)"
                />
            </section>

            <section class="grid gap-4 lg:grid-cols-3">
                <div class="surface p-5 lg:col-span-2">
                    <h2 class="font-semibold">Calls, last 4 weeks</h2>
                    <LineChart
                        class="mt-4"
                        :labels="report.chart.days"
                        :values="report.chart.calls"
                        unit="calls"
                    />
                </div>
                <div class="surface p-5">
                    <h2 class="font-semibold">Complaints</h2>
                    <LineChart
                        class="mt-4"
                        color="var(--destructive)"
                        :labels="report.chart.days"
                        :values="report.chart.complaints"
                        unit="complaints"
                    />
                </div>
            </section>

            <section class="grid gap-4 lg:grid-cols-3">
                <div class="surface p-5">
                    <h2 class="mb-4 font-semibold">How callers felt</h2>
                    <SegmentBar
                        :segments="[
                            {
                                label: 'Happy',
                                value: report.mood.happy,
                                color: 'bg-emerald-500',
                            },
                            {
                                label: 'Neutral',
                                value: report.mood.neutral,
                                color: 'bg-sky-500',
                            },
                            {
                                label: 'Unhappy',
                                value: report.mood.unhappy,
                                color: 'bg-rose-500',
                            },
                        ]"
                    />
                </div>
                <div class="surface p-5">
                    <h2 class="font-semibold">Best hours to call</h2>
                    <ul v-if="report.hours.length" class="mt-3 space-y-2">
                        <li
                            v-for="h in report.hours"
                            :key="h.hour"
                            class="flex justify-between text-sm"
                        >
                            <span>{{ clock(h.hour) }}</span>
                            <span class="text-muted-foreground"
                                >{{ h.rate }}% answered of {{ h.calls }}</span
                            >
                        </li>
                    </ul>
                    <p v-else class="mt-2 text-sm text-muted-foreground">
                        Needs at least 5 calls in the same hour.
                    </p>
                </div>
                <div class="surface p-5">
                    <h2 class="flex items-center gap-2 font-semibold">
                        <ThumbsUp class="size-4 text-emerald-500" /> What people
                        liked
                    </h2>
                    <ul v-if="report.praise.length" class="mt-3 space-y-2">
                        <li v-for="(p, n) in report.praise" :key="n">
                            <Link
                                :href="teamUrl(`/calling/calls/${p.call_id}`)"
                                class="text-sm hover:underline"
                                >“{{ p.quote }}”</Link
                            >
                        </li>
                    </ul>
                    <p v-else class="mt-2 text-sm text-muted-foreground">
                        No compliments yet.
                    </p>
                </div>
            </section>

            <section v-if="agentResults.length" class="surface p-5">
                <h2 class="font-semibold">Results by agent, last 7 days</h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    Answered calls that ended in interest, a booking or a
                    request to be called back.
                </p>
                <ul class="mt-4 grid gap-4 sm:grid-cols-2">
                    <li v-for="a in agentResults" :key="a.id">
                        <div class="flex justify-between gap-3 text-sm">
                            <span class="truncate font-medium">{{
                                a.name
                            }}</span>
                            <span class="shrink-0 text-muted-foreground"
                                >{{ a.successRate }}% ·
                                {{ a.calls.toLocaleString('en') }}
                                {{ a.calls === 1 ? 'call' : 'calls' }}</span
                            >
                        </div>
                        <div
                            class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-muted"
                        >
                            <div
                                class="h-full rounded-full bg-primary"
                                :style="{ width: `${a.successRate}%` }"
                            />
                        </div>
                    </li>
                </ul>
            </section>

            <section v-if="report.issues.length" class="grid gap-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-lg font-semibold">
                            What keeps coming up
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            Open one to see what people said and what to do.
                        </p>
                    </div>
                    <nav
                        class="inline-flex max-w-full [scrollbar-width:none] gap-1 overflow-x-auto rounded-full border bg-card/70 p-1 shadow-sm"
                    >
                        <button
                            v-for="f in filters"
                            :key="f.key"
                            type="button"
                            :aria-pressed="filter === f.key"
                            class="rounded-full px-3 py-1.5 text-sm font-medium whitespace-nowrap transition-all"
                            :class="
                                filter === f.key
                                    ? 'bg-primary text-primary-foreground shadow-xs'
                                    : 'text-muted-foreground hover:bg-accent hover:text-foreground'
                            "
                            @click="filter = f.key"
                        >
                            {{ f.label }} · {{ f.count }}
                        </button>
                    </nav>
                </div>

                <EmptyState
                    v-if="!shown.length"
                    :title="`No ${filterNouns[filter]} right now`"
                    description="Nothing of this kind has come up in your recent calls. Try another tab."
                />
                <div v-else class="grid gap-3 md:grid-cols-2">
                    <button
                        v-for="(i, n) in shown"
                        :key="`${i.kind}|${i.topic}`"
                        type="button"
                        class="group relative animate-rise overflow-hidden surface surface-hover p-5 text-left"
                        :style="{ '--i': n }"
                        @click="openKey = `${i.kind}|${i.topic}`"
                    >
                        <span
                            class="absolute inset-y-0 left-0 w-1"
                            :class="kinds[i.kind].bar"
                        />
                        <span class="flex items-start justify-between gap-3">
                            <span class="min-w-0">
                                <span class="flex flex-wrap items-center gap-2">
                                    <span
                                        class="rounded-full px-2 py-0.5 text-xs font-medium"
                                        :class="kinds[i.kind].tone"
                                        >{{ kinds[i.kind].label }}</span
                                    >
                                    <span
                                        v-if="i.status !== 'open'"
                                        class="rounded-full bg-muted px-2 py-0.5 text-xs font-medium capitalize"
                                        >{{ i.status }}</span
                                    >
                                </span>
                                <span
                                    class="mt-2 block text-lg leading-tight font-semibold capitalize"
                                    >{{ i.topic }}</span
                                >
                            </span>
                            <MiniBars
                                :values="i.weeks"
                                class="mt-1 w-20 shrink-0"
                            />
                        </span>
                        <span
                            class="mt-3 flex items-center gap-1.5 text-sm text-muted-foreground"
                        >
                            <TrendingUp
                                v-if="i.week > i.before"
                                class="size-4 text-rose-500"
                            />
                            <TrendingDown
                                v-else-if="i.week < i.before"
                                class="size-4 text-emerald-500"
                            />
                            <template
                                v-if="i.status === 'fixed' && !i.since_marked"
                                >Nothing since you marked it fixed</template
                            >
                            <template v-else>{{ trend(i) }}</template>
                        </span>
                        <span
                            class="mt-4 flex items-center justify-between text-sm"
                        >
                            <span class="text-muted-foreground"
                                >{{ i.total }}
                                {{ i.total === 1 ? 'call' : 'calls' }} in
                                all</span
                            >
                            <span
                                class="inline-flex items-center gap-1 font-medium text-primary"
                                >See details<ChevronRight
                                    class="size-4 transition-transform group-hover:translate-x-0.5"
                            /></span>
                        </span>
                    </button>
                </div>
            </section>

            <AppModal
                v-if="selected"
                :open="true"
                :title="
                    selected.topic.charAt(0).toUpperCase() +
                    selected.topic.slice(1)
                "
                :description="`${kinds[selected.kind].label} · ${trend(selected)}`"
                wide
                @update:open="(v) => !v && closeIssue()"
            >
                <div class="space-y-5">
                    <div>
                        <p class="text-sm font-semibold">What people said</p>
                        <ul class="mt-2 grid gap-2">
                            <li
                                v-for="(e, n) in selected.examples"
                                :key="n"
                                class="rounded-xl border bg-muted/40 p-3"
                            >
                                <p class="text-sm">“{{ e.quote }}”</p>
                                <Link
                                    :href="
                                        teamUrl(`/calling/calls/${e.call_id}`)
                                    "
                                    class="mt-1 inline-block text-xs font-medium text-primary underline underline-offset-4"
                                    >Open call {{ e.call_id }}</Link
                                >
                            </li>
                        </ul>
                    </div>
                    <div
                        v-if="selected.advice"
                        class="rounded-xl bg-primary/8 p-4"
                    >
                        <p
                            class="flex items-center gap-1.5 text-sm font-semibold"
                        >
                            <PhoneCall class="size-4 text-primary" />What you
                            can do
                        </p>
                        <ul class="mt-2 list-disc space-y-1 pl-5 text-sm">
                            <li v-for="a in selected.advice" :key="a">
                                {{ a }}
                            </li>
                        </ul>
                    </div>
                    <form
                        v-if="teaching === openKey"
                        class="grid gap-2 rounded-xl border p-4"
                        @submit.prevent="teach"
                    >
                        <label class="text-sm font-semibold" for="lesson-answer"
                            >What should your agent say about this?</label
                        >
                        <textarea
                            id="lesson-answer"
                            v-model="lesson.answer"
                            rows="3"
                            maxlength="400"
                            class="w-full rounded-lg border bg-card px-3 py-2 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
                            placeholder="e.g. Yes, we accept Hygeia and AXA Mansard."
                        />
                        <SelectField
                            v-if="agents.length > 1"
                            :model-value="String(lesson.agent_id)"
                            :options="
                                agents.map((a) => ({
                                    value: String(a.id),
                                    label: a.name,
                                }))
                            "
                            placeholder="Agent to teach"
                            @update:model-value="
                                (v) => (lesson.agent_id = Number(v))
                            "
                        />
                        <p
                            v-if="lesson.errors.answer"
                            role="alert"
                            class="text-sm text-destructive"
                        >
                            {{ lesson.errors.answer }}
                        </p>
                        <div class="flex gap-2">
                            <Button
                                type="submit"
                                size="sm"
                                class="rounded-full"
                                :disabled="
                                    !lesson.answer.trim() || lesson.processing
                                "
                                >Save to agent</Button
                            >
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                class="rounded-full"
                                @click="teaching = null"
                                >Cancel</Button
                            >
                        </div>
                    </form>
                </div>
                <template #footer>
                    <div class="mr-auto flex flex-wrap gap-2">
                        <Button
                            v-if="
                                reading &&
                                selected.total &&
                                (!selected.advice || selected.advice_is_old)
                            "
                            size="sm"
                            class="rounded-full"
                            :disabled="asking !== null"
                            @click="advise(selected)"
                        >
                            <LoaderCircle
                                v-if="asking === openKey"
                                class="size-4 animate-spin"
                            />
                            <PhoneCall v-else class="size-4" />
                            {{
                                selected.advice
                                    ? 'Suggest again'
                                    : 'What can I do?'
                            }}
                        </Button>
                        <Button
                            v-if="
                                agents.length &&
                                selected.total &&
                                selected.kind !== 'complaint'
                            "
                            size="sm"
                            variant="outline"
                            class="rounded-full"
                            @click="startTeaching(selected)"
                            >Teach my agent</Button
                        >
                    </div>
                    <template v-if="selected.total">
                        <Button
                            v-if="selected.status === 'open'"
                            size="sm"
                            variant="outline"
                            class="rounded-full"
                            @click="mark(selected, 'noted')"
                            >I have seen this</Button
                        >
                        <Button
                            v-if="selected.status !== 'fixed'"
                            size="sm"
                            variant="outline"
                            class="rounded-full"
                            @click="mark(selected, 'fixed')"
                            >Mark as fixed</Button
                        >
                    </template>
                    <Button
                        v-if="selected.status !== 'open'"
                        size="sm"
                        variant="ghost"
                        class="rounded-full"
                        @click="mark(selected, 'open')"
                        >Reopen</Button
                    >
                </template>
            </AppModal>
        </template>

        <section v-if="weekly" class="grid gap-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-lg font-semibold">Weekly report</h2>
                <div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="r in weeklyReports"
                        :key="r.id"
                        type="button"
                        class="rounded-full border px-3 py-1 text-sm transition-all duration-200 active:scale-95"
                        :class="
                            r.id === weekly.id
                                ? 'border-primary bg-primary text-primary-foreground shadow-xs'
                                : 'bg-background/60 text-muted-foreground hover:border-primary/40 hover:text-foreground'
                        "
                        @click="reportId = r.id"
                    >
                        {{ day(r.week_start) }}
                    </button>
                </div>
            </div>

            <div :key="weekly.id" class="grid animate-rise gap-5 surface p-5">
                <div class="grid gap-3 sm:grid-cols-3">
                    <div
                        v-for="t in reportTiles"
                        :key="t.label"
                        class="rounded-2xl bg-muted/50 px-4 py-3"
                    >
                        <p class="text-sm text-muted-foreground">
                            {{ t.label }}
                        </p>
                        <p class="text-3xl font-semibold tracking-tight">
                            {{ t.now }}
                        </p>
                        <p class="mt-1 text-xs font-medium" :class="t.tone">
                            {{ t.change }}
                        </p>
                    </div>
                </div>

                <div v-if="weekly.data.issues.length" class="grid gap-2">
                    <p class="text-sm font-medium">What came up</p>
                    <ul class="grid gap-2">
                        <li
                            v-for="i in weekly.data.issues"
                            :key="`${i.kind}|${i.topic}`"
                            class="flex items-center justify-between gap-3 rounded-xl border bg-background/60 px-4 py-2.5 text-sm"
                        >
                            <span>
                                <span class="font-medium capitalize">{{
                                    i.topic
                                }}</span>
                                <span class="text-muted-foreground">
                                    ·
                                    {{
                                        kinds[i.kind].label.toLowerCase()
                                    }}</span
                                >
                            </span>
                            <span
                                class="rounded-full px-2.5 py-0.5 text-xs font-medium"
                                :class="
                                    i.week > i.before
                                        ? 'bg-amber-400/20 text-amber-700 dark:text-amber-300'
                                        : 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'
                                "
                                >{{ i.week }} this week ·
                                {{ i.before }} before</span
                            >
                        </li>
                    </ul>
                </div>

                <div v-if="weekly.data.fixed.length" class="grid gap-2">
                    <p class="text-sm font-medium">Things you fixed</p>
                    <ul class="grid gap-2 sm:grid-cols-2">
                        <li
                            v-for="f in weekly.data.fixed"
                            :key="f.topic"
                            class="rounded-xl bg-emerald-500/10 px-4 py-2.5 text-sm"
                        >
                            <span class="font-medium capitalize">{{
                                f.topic
                            }}</span>
                            <span class="text-muted-foreground">
                                ·
                                {{
                                    f.since
                                        ? `came back ${f.since} times`
                                        : 'quiet since you fixed it'
                                }}</span
                            >
                        </li>
                    </ul>
                </div>

                <div
                    v-if="weekly.data.advice"
                    class="rounded-2xl border border-primary/20 bg-primary/5 p-4"
                >
                    <p class="font-semibold">
                        What you can do about {{ weekly.data.advice.topic }}
                    </p>
                    <ul class="mt-2 grid gap-1.5 text-sm">
                        <li
                            v-for="a in weekly.data.advice.actions"
                            :key="a"
                            class="flex gap-2"
                        >
                            <span class="text-primary">→</span>{{ a }}
                        </li>
                    </ul>
                </div>
            </div>
        </section>

        <InsightChat
            v-model:open="chatting"
            :chat="chat"
            :with-tests="withTests"
        />
    </div>
</template>
