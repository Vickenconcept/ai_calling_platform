<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    Bot,
    ChevronRight,
    PauseCircle,
    PlayCircle,
    ShieldAlert,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import AdminCallChat from '@/components/calling/AdminCallChat.vue';
import AppModal from '@/components/calling/AppModal.vue';
import EmptyState from '@/components/calling/EmptyState.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import SectionTabs from '@/components/calling/SectionTabs.vue';
import SelectField from '@/components/calling/SelectField.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
import TranscriptChat from '@/components/calling/TranscriptChat.vue';
import { Button } from '@/components/ui/button';
import { useCallingNav } from '@/composables/useCallingNav';
import type { Paginated } from '@/types';

const { adminTabs } = useCallingNav();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Platform', href: '/admin/numbers' }] },
});

type Row = {
    id: number;
    workspace: string;
    direction: string | null;
    from_number: string | null;
    to_number: string | null;
    status: string;
    outcome: string | null;
    duration_seconds: number | null;
    is_test: boolean;
    created_at: string;
};
type Detail = Row & {
    disconnection_reason: string | null;
    summary: string | null;
    transcript: string | null;
    error: string | null;
};
type Flag = {
    kind: string;
    team_id: number;
    workspace: string;
    title: string;
    detail: string;
    count: number;
    filter: Record<string, string | number>;
};
type Filters = {
    workspace: number | null;
    days: number;
    outcome: string | null;
    q: string | null;
};

const props = defineProps<{
    workspaces: { id: number; name: string }[];
    filters: Filters;
    paused: boolean;
    figures: Record<
        | 'calls'
        | 'minutes'
        | 'answered'
        | 'no_answer'
        | 'failed'
        | 'opted_out'
        | 'tests',
        number
    >;
    busiest: {
        id: number;
        name: string;
        calls: number;
        minutes: number;
        paused: boolean;
    }[];
    flags: Flag[];
    calls: Paginated<Row>;
    selected: Detail | null;
    chat: {
        messages: {
            id: number;
            role: string;
            content: string;
            citations: number[];
            at: string | null;
            workspace: number | null;
        }[];
        available: boolean;
    };
}>();

const outcomes = [
    ['interested', 'Interested'],
    ['not_interested', 'Not interested'],
    ['callback_requested', 'Wants a call back'],
    ['appointment_booked', 'Appointment booked'],
    ['opted_out', 'Asked to stop'],
    ['wrong_number', 'Wrong number'],
    ['hung_up', 'Hung up early'],
    ['no_answer', 'No answer'],
    ['voicemail', 'Voicemail'],
    ['failed', 'Failed'],
    ['none', 'No result yet'],
] as const;

const go = (change: Record<string, string | number | null>, extra = {}) => {
    const next = { ...props.filters, ...change, ...extra } as Record<
        string,
        string | number | null
    >;
    const query = Object.fromEntries(
        Object.entries(next).filter(([, v]) => v !== null && v !== ''),
    );
    router.get('/admin/calls', query, {
        preserveScroll: true,
        preserveState: true,
    });
};
const search = ref(props.filters.q ?? '');
const workspaceName = computed(
    () =>
        props.workspaces.find((w) => w.id === props.filters.workspace)?.name ??
        null,
);
const chatOpen = ref(false);

const pause = (teamId: number, paused: boolean) =>
    router.put(
        `/admin/calls/workspaces/${teamId}/pause`,
        { paused },
        { preserveScroll: true },
    );

const closeCall = () =>
    router.get(
        '/admin/calls',
        Object.fromEntries(
            Object.entries(props.filters).filter(
                ([, v]) => v !== null && v !== '',
            ),
        ),
        { preserveScroll: true, preserveState: true },
    );
const open = computed({
    get: () => props.selected !== null,
    set: (v: boolean) => !v && closeCall(),
});
const openCall = (id: number) =>
    router.get(
        '/admin/calls',
        {
            ...Object.fromEntries(
                Object.entries(props.filters).filter(
                    ([, v]) => v !== null && v !== '',
                ),
            ),
            call: id,
        },
        { preserveScroll: true, preserveState: true },
    );

const tiles = computed(() => [
    ['Calls', props.figures.calls],
    ['Minutes', props.figures.minutes],
    ['Answered', props.figures.answered],
    ['No answer', props.figures.no_answer],
    ['Failed', props.figures.failed],
    ['Asked to stop', props.figures.opted_out],
]);
const duration = (s: number | null) =>
    s ? `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}` : '–';
const when = (iso: string) =>
    new Date(iso).toLocaleString('en', {
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    });
const tone: Record<string, string> = {
    spike: 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
    repeat: 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
    opted_out: 'bg-rose-500/15 text-rose-700 dark:text-rose-300',
    failing: 'bg-rose-500/15 text-rose-700 dark:text-rose-300',
};
</script>

<template>
    <Head title="Calls" />
    <div class="flex flex-1 flex-col gap-6 p-4 sm:p-6">
        <PageHeader
            title="Platform"
            description="Every call on the platform, and what looks wrong."
        >
            <Button class="rounded-full" @click="chatOpen = true"
                ><Bot /> Ask the assistant</Button
            >
        </PageHeader>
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
                    (v) => go({ workspace: v === 'all' ? null : Number(v) })
                "
            />
            <SelectField
                :model-value="String(filters.days)"
                :options="[
                    { value: '1', label: 'Last day' },
                    { value: '7', label: 'Last 7 days' },
                    { value: '30', label: 'Last 30 days' },
                ]"
                @update:model-value="(v) => go({ days: Number(v) })"
            />
            <SelectField
                :model-value="filters.outcome ?? 'all'"
                :options="[
                    { value: 'all', label: 'Any result' },
                    ...outcomes.map(([value, label]) => ({ value, label })),
                ]"
                @update:model-value="
                    (v) => go({ outcome: v === 'all' ? null : v })
                "
            />
            <form @submit.prevent="go({ q: search.trim() || null })">
                <input
                    v-model="search"
                    maxlength="80"
                    aria-label="Search by number or words"
                    placeholder="Number or words, then Enter"
                    class="h-9 w-full rounded-md border bg-card px-3 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
                />
            </form>
        </div>

        <div
            v-if="filters.workspace"
            class="flex flex-wrap items-center justify-between gap-3 surface p-4"
        >
            <p class="text-sm">
                <span class="font-semibold">{{ workspaceName }}</span>
                <span v-if="paused" class="ml-2 text-destructive"
                    >Calls are paused</span
                >
            </p>
            <Button
                size="sm"
                :variant="paused ? 'default' : 'outline'"
                @click="pause(filters.workspace, !paused)"
            >
                <component :is="paused ? PlayCircle : PauseCircle" />
                {{ paused ? 'Allow calls again' : 'Pause all calls' }}
            </Button>
        </div>

        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            <div
                v-for="[label, value] in tiles"
                :key="label"
                class="surface p-4"
            >
                <p class="text-2xl font-bold">{{ value }}</p>
                <p class="text-sm text-muted-foreground">{{ label }}</p>
            </div>
        </div>

        <section v-if="flags.length" class="grid gap-3">
            <h2 class="flex items-center gap-2 font-semibold">
                <ShieldAlert class="size-4 text-amber-500" /> Worth a look
            </h2>
            <article
                v-for="(f, n) in flags"
                :key="n"
                class="flex flex-wrap items-center gap-3 surface p-4"
            >
                <div class="min-w-0 flex-1">
                    <p class="flex flex-wrap items-center gap-2 font-medium">
                        {{ f.title }}
                        <span
                            class="rounded-full px-2 py-0.5 text-xs font-medium"
                            :class="tone[f.kind]"
                            >{{ f.workspace }}</span
                        >
                    </p>
                    <p class="text-sm text-muted-foreground">{{ f.detail }}</p>
                </div>
                <Button
                    size="sm"
                    variant="outline"
                    @click="
                        go(
                            {
                                workspace: null,
                                days: 7,
                                outcome: null,
                                q: null,
                            },
                            f.filter,
                        )
                    "
                    >See the calls</Button
                >
                <Button
                    size="sm"
                    variant="outline"
                    @click="pause(f.team_id, true)"
                    ><PauseCircle /> Pause workspace</Button
                >
            </article>
        </section>

        <section v-if="busiest.length" class="grid gap-3">
            <h2 class="font-semibold">Busiest workspaces</h2>
            <div class="divide-y surface">
                <button
                    v-for="w in busiest"
                    :key="w.id"
                    type="button"
                    class="flex w-full items-center gap-3 px-4 py-3 text-left hover:bg-accent/40"
                    @click="go({ workspace: w.id })"
                >
                    <span class="min-w-0 flex-1 truncate font-medium">{{
                        w.name
                    }}</span>
                    <span v-if="w.paused" class="text-xs text-destructive"
                        >Paused</span
                    >
                    <span class="text-sm text-muted-foreground"
                        >{{ w.calls }} calls · {{ w.minutes }} min</span
                    >
                    <ChevronRight class="size-4 text-muted-foreground" />
                </button>
            </div>
        </section>

        <EmptyState
            v-if="!calls.data.length"
            title="No calls match"
            description="Try a longer period or clear a filter."
        />
        <div v-else class="overflow-hidden surface">
            <ul class="divide-y">
                <li v-for="c in calls.data" :key="c.id">
                    <button
                        type="button"
                        class="flex w-full items-center gap-3 px-4 py-3 text-left transition-colors hover:bg-accent/40 sm:px-5"
                        @click="openCall(c.id)"
                    >
                        <span class="min-w-0 flex-1">
                            <span class="block truncate font-medium"
                                >{{
                                    c.direction === 'inbound'
                                        ? `From ${c.from_number ?? 'unknown'}`
                                        : `To ${c.to_number ?? 'unknown'}`
                                }}<span
                                    v-if="c.is_test"
                                    class="ml-1 text-xs text-muted-foreground"
                                    >(test)</span
                                ></span
                            >
                            <span
                                class="block truncate text-sm text-muted-foreground"
                                >{{ c.workspace }} · {{ when(c.created_at) }} ·
                                {{ duration(c.duration_seconds) }}</span
                            >
                        </span>
                        <StatusBadge :status="c.outcome ?? c.status" />
                        <ChevronRight
                            class="size-4 shrink-0 text-muted-foreground"
                        />
                    </button>
                </li>
            </ul>
            <div
                v-if="calls.last_page > 1"
                class="flex items-center justify-end gap-2 border-t p-3 text-sm"
            >
                <Button
                    size="sm"
                    variant="outline"
                    :disabled="calls.current_page <= 1"
                    @click="go({}, { page: calls.current_page - 1 })"
                    >Previous</Button
                >
                <span class="text-muted-foreground"
                    >{{ calls.current_page }} / {{ calls.last_page }}</span
                >
                <Button
                    size="sm"
                    variant="outline"
                    :disabled="calls.current_page >= calls.last_page"
                    @click="go({}, { page: calls.current_page + 1 })"
                    >Next</Button
                >
            </div>
        </div>

        <AppModal
            v-model:open="open"
            :title="`Call ${selected?.id ?? ''}`"
            :description="
                selected
                    ? `${selected.workspace} · ${when(selected.created_at)}`
                    : ''
            "
            wide
        >
            <div v-if="selected" class="grid gap-4 text-sm">
                <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div>
                        <dt class="text-muted-foreground">From</dt>
                        <dd class="font-medium break-all">
                            {{ selected.from_number ?? '–' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">To</dt>
                        <dd class="font-medium break-all">
                            {{ selected.to_number ?? '–' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Length</dt>
                        <dd class="font-medium">
                            {{ duration(selected.duration_seconds) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Result</dt>
                        <dd>
                            <StatusBadge
                                :status="selected.outcome ?? selected.status"
                            />
                        </dd>
                    </div>
                </dl>
                <p v-if="selected.error" class="text-destructive">
                    {{ selected.error }}
                </p>
                <div v-if="selected.summary">
                    <p class="mb-1 font-semibold">Summary</p>
                    <p class="text-muted-foreground">{{ selected.summary }}</p>
                </div>
                <div>
                    <p class="mb-1 font-semibold">What was said</p>
                    <TranscriptChat
                        v-if="selected.transcript"
                        class="max-h-80"
                        :transcript="selected.transcript"
                        agent-name="Agent"
                        person-name="Customer"
                    />
                    <p v-else class="text-muted-foreground">
                        Nothing was said, or it has not arrived yet.
                    </p>
                </div>
            </div>
        </AppModal>

        <AdminCallChat
            v-model:open="chatOpen"
            :messages="chat.messages"
            :available="chat.available"
            :workspace="filters.workspace"
            :workspace-name="workspaceName"
        />
    </div>
</template>
