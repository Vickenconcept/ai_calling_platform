<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    CalendarCheck,
    Frown,
    LoaderCircle,
    MessageCircle,
    MessageSquareWarning,
    PhoneCall,
    PhoneIncoming,
    Siren,
    Sparkles,
    ThumbsUp,
    TrendingDown,
    TrendingUp,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import LineChart from '@/components/calling/charts/LineChart.vue';
import MiniBars from '@/components/calling/charts/MiniBars.vue';
import SegmentBar from '@/components/calling/charts/SegmentBar.vue';
import EmptyState from '@/components/calling/EmptyState.vue';
import InsightChat from '@/components/calling/InsightChat.vue';
import type { Chat } from '@/components/calling/InsightChat.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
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
const chatting = ref(false);

const kinds = {
    complaint: {
        label: 'Complaint',
        tone: 'bg-rose-500/15 text-rose-700 dark:text-rose-300',
    },
    request: {
        label: 'Request',
        tone: 'bg-sky-500/15 text-sky-700 dark:text-sky-300',
    },
    unanswered: {
        label: 'Unanswered question',
        tone: 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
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
            <Button class="rounded-full" @click="chatting = true">
                <MessageCircle class="size-4" /> Ask your calls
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
                    class="flex surface-hover animate-rise items-center gap-3 surface p-4"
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

            <section
                class="grid grid-cols-2 gap-3 md:grid-cols-3 2xl:grid-cols-5"
            >
                <StatCard
                    v-for="(c, n) in cards"
                    :key="c.key"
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

            <section v-if="report.issues.length" class="grid gap-3">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="text-lg font-semibold">What keeps coming up</h2>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="f in [
                                'all',
                                'complaint',
                                'request',
                                'unanswered',
                            ] as const"
                            :key="f"
                            type="button"
                            :aria-pressed="filter === f"
                            class="rounded-full border px-3 py-1 text-sm"
                            :class="
                                filter === f
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'bg-card text-muted-foreground'
                            "
                            @click="filter = f"
                        >
                            {{ f === 'all' ? 'All' : kinds[f].label }}
                        </button>
                    </div>
                </div>

                <details
                    v-for="i in shown"
                    :key="`${i.kind}|${i.topic}`"
                    class="surface p-4"
                >
                    <summary class="flex cursor-pointer items-center gap-3">
                        <span class="min-w-0 flex-1">
                            <span class="flex flex-wrap items-center gap-2">
                                <span class="font-semibold capitalize">{{
                                    i.topic
                                }}</span>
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
                                class="mt-1 flex items-center gap-1.5 text-sm text-muted-foreground"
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
                                    v-if="
                                        i.status === 'fixed' && !i.since_marked
                                    "
                                    >Nothing since you marked it fixed</template
                                >
                                <template v-else>{{ trend(i) }}</template>
                            </span>
                        </span>
                        <MiniBars :values="i.weeks" class="w-20 shrink-0" />
                    </summary>

                    <div class="mt-4 space-y-4 border-t pt-4">
                        <ul class="space-y-2">
                            <li v-for="(e, n) in i.examples" :key="n">
                                <p class="text-sm">“{{ e.quote }}”</p>
                                <Link
                                    :href="
                                        teamUrl(`/calling/calls/${e.call_id}`)
                                    "
                                    class="text-xs font-medium text-primary underline underline-offset-4"
                                    >Open call {{ e.call_id }}</Link
                                >
                            </li>
                        </ul>
                        <div v-if="i.advice" class="rounded-xl bg-muted/60 p-4">
                            <p class="text-sm font-semibold">What you can do</p>
                            <ul class="mt-2 list-disc space-y-1 pl-5 text-sm">
                                <li v-for="a in i.advice" :key="a">{{ a }}</li>
                            </ul>
                        </div>
                        <form
                            v-if="teaching === `${i.kind}|${i.topic}`"
                            class="grid gap-2 rounded-xl border p-4"
                            @submit.prevent="teach"
                        >
                            <label
                                class="text-sm font-semibold"
                                :for="`lesson-${i.kind}-${i.topic}`"
                                >What should your agent say about this?</label
                            >
                            <textarea
                                :id="`lesson-${i.kind}-${i.topic}`"
                                v-model="lesson.answer"
                                rows="3"
                                maxlength="400"
                                class="w-full rounded-lg border bg-card px-3 py-2 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
                                placeholder="e.g. Yes, we accept Hygeia and AXA Mansard."
                            />
                            <select
                                v-if="agents.length > 1"
                                v-model="lesson.agent_id"
                                aria-label="Agent to teach"
                                class="w-full rounded-lg border bg-card px-3 py-2 text-sm"
                            >
                                <option
                                    v-for="a in agents"
                                    :key="a.id"
                                    :value="a.id"
                                >
                                    {{ a.name }}
                                </option>
                            </select>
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
                                    :disabled="
                                        !lesson.answer.trim() ||
                                        lesson.processing
                                    "
                                    >Save to agent</Button
                                >
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    @click="teaching = null"
                                    >Cancel</Button
                                >
                            </div>
                        </form>
                        <div class="flex flex-wrap gap-2">
                            <Button
                                v-if="
                                    reading &&
                                    i.total &&
                                    (!i.advice || i.advice_is_old)
                                "
                                size="sm"
                                :disabled="asking !== null"
                                @click="advise(i)"
                            >
                                <LoaderCircle
                                    v-if="asking === `${i.kind}|${i.topic}`"
                                    class="size-4 animate-spin"
                                />
                                <Sparkles v-else class="size-4" />
                                {{
                                    i.advice
                                        ? 'Suggest again'
                                        : 'What can I do?'
                                }}
                            </Button>
                            <Button
                                v-if="
                                    agents.length &&
                                    i.total &&
                                    i.kind !== 'complaint'
                                "
                                size="sm"
                                variant="outline"
                                @click="startTeaching(i)"
                                >Teach my agent</Button
                            >
                            <template v-if="i.total">
                                <Button
                                    v-if="i.status === 'open'"
                                    size="sm"
                                    variant="outline"
                                    @click="mark(i, 'noted')"
                                    >I have seen this</Button
                                >
                                <Button
                                    v-if="i.status !== 'fixed'"
                                    size="sm"
                                    variant="outline"
                                    @click="mark(i, 'fixed')"
                                    >Mark as fixed</Button
                                >
                            </template>
                            <Button
                                v-if="i.status !== 'open'"
                                size="sm"
                                variant="ghost"
                                @click="mark(i, 'open')"
                                >Reopen</Button
                            >
                        </div>
                    </div>
                </details>
            </section>
        </template>

        <section v-if="weeklyReports.length" class="grid gap-3">
            <h2 class="text-lg font-semibold">Weekly reports</h2>
            <details v-for="r in weeklyReports" :key="r.id" class="surface p-4">
                <summary class="cursor-pointer font-semibold">
                    Week of {{ day(r.week_start) }}
                </summary>
                <div class="mt-3 space-y-1 border-t pt-3 text-sm">
                    <p>
                        {{ r.data.week.calls }} calls,
                        {{ r.data.week.complaints }} complaints,
                        {{ r.data.week.appointments }} appointments ({{
                            r.data.before.calls
                        }}, {{ r.data.before.complaints }},
                        {{ r.data.before.appointments }} the week before).
                    </p>
                    <p v-for="i in r.data.issues" :key="`${i.kind}|${i.topic}`">
                        <span class="capitalize">{{ i.topic }}</span> ({{
                            kinds[i.kind].label.toLowerCase()
                        }}): {{ i.week }}, {{ i.before }} before
                    </p>
                    <p v-for="f in r.data.fixed" :key="f.topic">
                        <span class="capitalize">{{ f.topic }}</span>:
                        {{
                            f.since
                                ? `came back ${f.since} times`
                                : 'quiet since you fixed it'
                        }}
                    </p>
                    <template v-if="r.data.advice">
                        <p class="pt-2 font-semibold">
                            What you can do about {{ r.data.advice.topic }}
                        </p>
                        <ul class="list-disc pl-5">
                            <li v-for="a in r.data.advice.actions" :key="a">
                                {{ a }}
                            </li>
                        </ul>
                    </template>
                </div>
            </details>
        </section>

        <InsightChat
            v-model:open="chatting"
            :chat="chat"
            :with-tests="withTests"
        />
    </div>
</template>
