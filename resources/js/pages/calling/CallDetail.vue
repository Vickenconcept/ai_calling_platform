<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Check, UserRound } from '@lucide/vue';
import { computed, ref } from 'vue';
import AgentAvatar from '@/components/calling/AgentAvatar.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
import TranscriptChat from '@/components/calling/TranscriptChat.vue';
import { Button } from '@/components/ui/button';
import { useTeamUrl } from '@/composables/useTeamUrl';
import type { CallRow } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Calls', href: '#' },
            { title: 'Call', href: '#' },
        ],
    },
});
const props = defineProps<{
    call: CallRow & {
        agent?: { id: number; name: string; use_case?: string | null } | null;
        transcript: string | null;
        recording_url: string | null;
        interest_score: number | null;
        disconnection_reason: string | null;
        analysed_at: string | null;
        mood: string | null;
        urgent: boolean;
        insights: {
            id: number;
            kind: 'complaint' | 'praise' | 'request' | 'unanswered';
            topic: string;
            detail: string;
            quote: string;
            severity: string;
        }[];
    };
    timeline: {
        step: string;
        label: string;
        at: string;
        note: string | null;
    }[];
    /** Asked for a person and nobody has dealt with it yet. */
    waiting: boolean;
    handled: { at: string; by: string | null } | null;
}>();
const { teamUrl } = useTeamUrl();
const saving = ref(false);
const mark = (handled: boolean) =>
    router.put(
        teamUrl(`/calling/calls/${props.call.id}/handled`),
        { handled },
        {
            preserveScroll: true,
            onStart: () => (saving.value = true),
            onFinish: () => (saving.value = false),
        },
    );

const person = computed(() => props.call.contact?.name ?? 'Caller');
const length = computed(() => {
    const seconds = props.call.duration_seconds ?? 0;

    return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
});

const clock = (iso: string) =>
    new Date(iso).toLocaleTimeString('en', {
        hour: 'numeric',
        minute: '2-digit',
        second: '2-digit',
    });
/** How long after the step before, so a delay is easy to see. */
const since = (i: number) => {
    if (i === 0) {
        return '';
    }

    const seconds = Math.round(
        (Date.parse(props.timeline[i].at) -
            Date.parse(props.timeline[i - 1].at)) /
            1000,
    );

    if (seconds < 1) {
        return '';
    }

    if (seconds < 60) {
        return `${seconds}s later`;
    }

    const minutes = Math.floor(seconds / 60);

    return minutes < 60
        ? `${minutes}m ${seconds % 60}s later`
        : `${Math.floor(minutes / 60)}h ${minutes % 60}m later`;
};

const kinds = {
    complaint: {
        label: 'Complaint',
        tone: 'bg-rose-500/15 text-rose-700 dark:text-rose-300',
    },
    praise: {
        label: 'Praise',
        tone: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300',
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
</script>

<template>
    <Head title="Call" />
    <!-- On a wide screen the page fills the window and each side scrolls by itself. -->
    <div
        class="flex flex-1 flex-col gap-6 p-6 lg:min-h-[34rem] lg:contain-size"
    >
        <PageHeader
            :title="`Call ${call.direction === 'inbound' ? 'from' : 'to'} ${call.contact?.name ?? call.to_number}`"
            :description="`${call.agent?.name ?? 'Agent'} · ${new Date(call.created_at).toLocaleString()}`"
        >
            <StatusBadge :status="call.outcome ?? call.status" />
        </PageHeader>
        <div
            v-if="waiting || handled"
            class="flex animate-rise flex-wrap items-center gap-3 rounded-2xl border px-4 py-3 text-sm"
            :class="waiting && 'border-amber-500/40 bg-amber-500/10'"
        >
            <component
                :is="waiting ? UserRound : Check"
                class="size-4 shrink-0"
            />
            <p class="min-w-0 flex-1">
                <template v-if="waiting"
                    ><span class="font-semibold">Needs a person.</span>
                    {{
                        call.urgent
                            ? 'This looks urgent. Call them back today.'
                            : 'They asked to be called back.'
                    }}</template
                >
                <template v-else-if="handled"
                    >Handled{{ handled.by ? ` by ${handled.by}` : '' }},
                    {{
                        new Date(handled.at).toLocaleString('en', {
                            month: 'short',
                            day: 'numeric',
                            hour: 'numeric',
                            minute: '2-digit',
                        })
                    }}</template
                >
            </p>
            <Button
                size="sm"
                class="rounded-full"
                :variant="waiting ? 'default' : 'outline'"
                :disabled="saving"
                @click="mark(waiting)"
                >{{ waiting ? 'Mark handled' : 'Reopen' }}</Button
            >
        </div>
        <div
            class="grid items-start gap-6 lg:min-h-0 lg:flex-1 lg:grid-cols-3 lg:grid-rows-1 lg:items-stretch"
        >
            <div
                class="space-y-6 lg:-m-2 lg:[scrollbar-width:thin] lg:[scrollbar-color:var(--border)_transparent] lg:overflow-y-auto lg:overscroll-contain lg:p-2"
            >
                <div class="animate-rise surface p-5" style="--i: 1">
                    <h2 class="font-semibold">Summary</h2>
                    <p class="mt-2 text-sm">
                        {{ call.summary ?? 'No summary yet.' }}
                    </p>
                    <div v-if="call.interest_score !== null" class="mt-4">
                        <div
                            class="flex justify-between text-xs text-muted-foreground"
                        >
                            <span>Interest</span
                            ><span>{{ call.interest_score }}/100</span>
                        </div>
                        <div
                            class="mt-1 h-2 overflow-hidden rounded-full bg-muted"
                        >
                            <div
                                class="h-full rounded-full bg-primary"
                                :style="{ width: `${call.interest_score}%` }"
                            />
                        </div>
                    </div>
                </div>
                <div
                    v-if="timeline.length"
                    class="animate-rise surface p-5"
                    style="--i: 2"
                >
                    <h2 class="font-semibold">What happened, step by step</h2>
                    <ol class="mt-3">
                        <li
                            v-for="(s, i) in timeline"
                            :key="s.step"
                            class="relative flex gap-3 pb-4 last:pb-0"
                        >
                            <span
                                v-if="i < timeline.length - 1"
                                class="absolute top-3 bottom-0 left-[5px] w-px bg-border"
                                aria-hidden="true"
                            />
                            <span
                                class="relative mt-1.5 size-2.5 shrink-0 rounded-full"
                                :class="s.note ? 'bg-amber-500' : 'bg-primary'"
                                aria-hidden="true"
                            />
                            <div class="min-w-0 flex-1 text-sm">
                                <div class="flex justify-between gap-3">
                                    <span class="font-medium">{{
                                        s.label
                                    }}</span>
                                    <time
                                        :datetime="s.at"
                                        class="shrink-0 text-muted-foreground tabular-nums"
                                        >{{ clock(s.at) }}</time
                                    >
                                </div>
                                <p
                                    v-if="since(i)"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ since(i) }}
                                </p>
                                <p
                                    v-if="s.note"
                                    class="mt-1 text-xs text-amber-700 dark:text-amber-300"
                                >
                                    {{ s.note }}
                                </p>
                            </div>
                        </li>
                    </ol>
                </div>
                <div class="animate-rise surface p-5" style="--i: 2">
                    <h2 class="font-semibold">Recording</h2>
                    <audio
                        v-if="call.recording_url"
                        :src="call.recording_url"
                        controls
                        class="mt-2 w-full"
                    />
                    <p v-else class="mt-2 text-sm text-muted-foreground">
                        No recording. Recording is off unless you turn it on in
                        Integrations.
                    </p>
                </div>
                <div
                    v-if="call.analysed_at"
                    class="animate-rise surface p-5"
                    style="--i: 3"
                >
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="mr-auto font-semibold">What came up</h2>
                        <span
                            v-if="call.urgent"
                            class="rounded-full bg-rose-600 px-2.5 py-0.5 text-xs font-medium text-white"
                            >Needs action today</span
                        >
                        <span
                            class="rounded-full bg-muted px-2.5 py-0.5 text-xs font-medium capitalize"
                            >{{ call.mood }}</span
                        >
                    </div>
                    <p
                        v-if="!call.insights.length"
                        class="mt-2 text-sm text-muted-foreground"
                    >
                        Nothing to report from this call.
                    </p>
                    <ul v-else class="mt-3 space-y-4">
                        <li v-for="i in call.insights" :key="i.id">
                            <div class="flex flex-wrap items-center gap-2">
                                <span
                                    class="rounded-full px-2.5 py-0.5 text-xs font-medium"
                                    :class="kinds[i.kind].tone"
                                    >{{ kinds[i.kind].label }}</span
                                >
                                <span class="text-sm font-medium capitalize">{{
                                    i.topic
                                }}</span>
                            </div>
                            <p class="mt-1 text-sm">{{ i.detail }}</p>
                            <p class="mt-1 text-sm text-muted-foreground">
                                “{{ i.quote }}”
                            </p>
                        </li>
                    </ul>
                </div>
            </div>
            <div class="lg:col-span-2 lg:min-h-0">
                <div
                    class="flex max-h-[75dvh] animate-rise flex-col surface p-4 lg:max-h-full"
                    style="--i: 4"
                >
                    <div class="flex shrink-0 items-center gap-3 border-b pb-3">
                        <AgentAvatar
                            :template="call.agent?.use_case"
                            class="size-10"
                        />
                        <div class="mr-auto min-w-0">
                            <h2 class="font-semibold">Conversation</h2>
                            <p class="truncate text-sm text-muted-foreground">
                                {{ call.agent?.name ?? 'Agent' }} and
                                {{ person }}
                            </p>
                        </div>
                        <span
                            v-if="call.duration_seconds"
                            class="rounded-full bg-muted px-2.5 py-1 text-xs font-medium tabular-nums"
                            >{{ length }}</span
                        >
                    </div>
                    <TranscriptChat
                        v-if="call.transcript"
                        class="mt-3 min-h-0 flex-1 lg:overscroll-contain"
                        :transcript="call.transcript"
                        :agent-name="call.agent?.name ?? 'Agent'"
                        :template="call.agent?.use_case"
                        :person-name="person"
                    />
                    <p v-else class="mt-4 text-sm text-muted-foreground">
                        No transcript yet.
                    </p>
                </div>
            </div>
        </div>
    </div>
</template>
