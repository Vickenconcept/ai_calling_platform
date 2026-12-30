<script setup lang="ts">
import { Head, Link, router, useForm, useHttp } from '@inertiajs/vue3';
import {
    Bot,
    Pause,
    Pencil,
    Phone,
    PhoneCall,
    Play,
    Plus,
    UserPlus,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import AgentAvatar from '@/components/calling/AgentAvatar.vue';
import AppModal from '@/components/calling/AppModal.vue';
import BackgroundStopped from '@/components/calling/BackgroundStopped.vue';
import EmptyState from '@/components/calling/EmptyState.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import SelectField from '@/components/calling/SelectField.vue';
import SimplePager from '@/components/calling/SimplePager.vue';
import StartCampaignModal from '@/components/calling/StartCampaignModal.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
import TestCallModal from '@/components/calling/TestCallModal.vue';
import TimeSelect from '@/components/calling/TimeSelect.vue';
import TimezoneSelect from '@/components/calling/TimezoneSelect.vue';
import Toggle from '@/components/calling/Toggle.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useRegion } from '@/composables/useRegion';
import { useTeamUrl } from '@/composables/useTeamUrl';

defineOptions({ layout: { breadcrumbs: [{ title: 'Campaigns', href: '#' }] } });

type Row = {
    id: number;
    name: string;
    status: string;
    agent?: { name: string; use_case?: string | null };
    total: number;
    pending: number;
    calling: number;
    retrying: number;
    completed: number;
    calling_hours_start: string;
    calling_hours_end: string;
    timezone: string;
    agent_id: number;
    phone_number_id: number | null;
    brief: string | null;
    calling_days: number[];
    /** Only on a draft from the phone app; its agent is a stand-in until one is chosen. */
    setup: { agentId?: string | null } | null;
};
const props = defineProps<{
    campaigns: Row[];
    stalled: { stopped: string | null; command: string | null } | null;
    agents: { id: number; name: string }[];
    numbers: {
        id: number;
        e164: string | null;
        label: string | null;
        shared: boolean;
    }[];
    defaults: Record<string, string | number | number[]>;
    goals: { id: string; label: string; brief: string }[];
    contactCount: number;
    contacts: { id: number; name: string | null }[];
    listCount: number;
    testNumber: string | null;
}>();
const { teamUrl } = useTeamUrl();
const open = ref(false);
const step = ref(0);
const stepNames = ['Basics', 'People', 'Schedule'];

const d = props.defaults;
const { info } = useRegion();
const form = useForm({
    name: '',
    agent_id: '',
    brief: '',
    phone_number_id: 'auto',
    timezone: info.value?.tz ?? String(d.timezone),
    calling_hours_start: String(d.calling_hours_start),
    calling_hours_end: String(d.calling_hours_end),
    calling_days: d.calling_days as number[],
    contact_list_ids: [] as number[],
    contact_ids: [] as number[],
    skip_other_campaigns: false,
});

const toggleOne = (id: number) =>
    (form.contact_ids = form.contact_ids.includes(id)
        ? form.contact_ids.filter((x) => x !== id)
        : [...form.contact_ids, id]);
type PickList = { id: number; name: string; contacts_count: number };
type PickPerson = { id: number; name: string | null; phone_e164: string };
const lookup = useHttp();
const finding = ref('');
const listSearch = ref('');
const listPage = ref(1);
const listLastPage = ref(1);
const shownLists = ref<PickList[]>([]);
const shownPeople = ref<PickPerson[]>([]);
/** Names of the lists ticked so far, kept so they stay visible when you page or search. */
const pickedLists = ref<PickList[]>([]);

async function loadLists() {
    try {
        const res = (await lookup.get(
            teamUrl(
                `/calling/campaigns/lists?page=${listPage.value}&q=${encodeURIComponent(listSearch.value)}`,
            ),
        )) as { data: PickList[]; last_page: number };
        shownLists.value = res.data;
        listLastPage.value = res.last_page;
    } catch {
        shownLists.value = [];
    }
}
async function loadPeople() {
    try {
        const res = (await lookup.get(
            teamUrl(
                `/calling/campaigns/people?q=${encodeURIComponent(finding.value)}`,
            ),
        )) as { data: PickPerson[] };
        shownPeople.value = res.data;
    } catch {
        shownPeople.value = [];
    }
}
const toggleList = (l: PickList) => {
    form.contact_list_ids = form.contact_list_ids.includes(l.id)
        ? form.contact_list_ids.filter((x) => x !== l.id)
        : [...form.contact_list_ids, l.id];
    pickedLists.value = pickedLists.value.filter((x) =>
        form.contact_list_ids.includes(x.id),
    );

    if (
        form.contact_list_ids.includes(l.id) &&
        !pickedLists.value.some((x) => x.id === l.id)
    ) {
        pickedLists.value.push(l);
    }
};
let lookupTimer: ReturnType<typeof setTimeout> | undefined;
watch(listSearch, () => {
    listPage.value = 1;
    clearTimeout(lookupTimer);
    lookupTimer = setTimeout(loadLists, 250);
});
watch(finding, () => {
    clearTimeout(lookupTimer);
    lookupTimer = setTimeout(loadPeople, 250);
});
watch(step, (now) => {
    if (now === 1 && !shownLists.value.length) {
        loadLists();
        loadPeople();
    }
});
const goListPage = (n: number) => {
    listPage.value = n;
    loadLists();
};

/** Who would be called, worked out by the server so it matches what is saved. */
type Audience = {
    will_call: number;
    skipped: number;
    elsewhere: number;
    cost_cents: number;
    short_cents: number | null;
};
const money = (cents: number) => `$${(cents / 100).toFixed(2)}`;
const audience = ref<Audience | null>(null);
const asking = useHttp({
    contact_list_ids: [] as number[],
    contact_ids: [] as number[],
    skip_other_campaigns: false,
});
let askTimer: ReturnType<typeof setTimeout> | undefined;
watch(
    () => [form.contact_list_ids, form.contact_ids, form.skip_other_campaigns],
    () => {
        clearTimeout(askTimer);

        if (!form.contact_list_ids.length && !form.contact_ids.length) {
            audience.value = null;

            return;
        }

        askTimer = setTimeout(async () => {
            asking.contact_list_ids = form.contact_list_ids;
            asking.contact_ids = form.contact_ids;
            asking.skip_other_campaigns = form.skip_other_campaigns;

            try {
                audience.value = (await asking.post(
                    teamUrl('/calling/campaigns/audience'),
                )) as Audience;
            } catch {
                audience.value = null;
            }
        }, 250);
    },
    { deep: true },
);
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
// A shared number is the platform's, so it is never shown: calls pick the right line for the country.
// A choice is only offered to a workspace that owns more than one number.
const canPickLine = computed(
    () => props.numbers.length > 1 && !props.numbers.some((n) => n.shared),
);
const numberOptions = computed(() => [
    { value: 'auto', label: 'Automatic' },
    ...props.numbers.map((n) => ({
        value: String(n.id),
        label: n.label ? `${n.label} (${n.e164})` : (n.e164 ?? ''),
    })),
]);
const toggleDay = (n: number) =>
    (form.calling_days = form.calling_days.includes(n)
        ? form.calling_days.filter((x) => x !== n)
        : [...form.calling_days, n].sort());
const basicsReady = computed(
    () => !!form.name && !!form.agent_id && props.numbers.length > 0,
);
const errors = computed(() => Object.values(form.errors));

const testing = ref<{ id: number; name: string } | null>(null);
const testLine = ref<number | null>(null);
const test = (c?: Row) => {
    testLine.value = c?.phone_number_id ?? null;
    testing.value =
        props.agents.find((a) => a.id === c?.agent_id) ??
        props.agents[0] ??
        null;
};

/** The draft being changed, or null while making a new one. */
const editing = ref<Row | null>(null);
const startNew = () => {
    if (editing.value) {
        editing.value = null;
        form.reset();
        pickedLists.value = [];
    }

    form.clearErrors();
    step.value = 0;
    open.value = true;
};
const edit = (c: Row) => {
    editing.value = c;
    form.reset();
    form.clearErrors();
    pickedLists.value = [];
    form.name = c.name;
    form.agent_id =
        (c.setup && !c.setup.agentId) ||
        !props.agents.some((a) => a.id === c.agent_id)
            ? ''
            : String(c.agent_id);
    form.brief = c.brief ?? '';
    form.phone_number_id = c.phone_number_id
        ? String(c.phone_number_id)
        : 'auto';
    form.timezone = c.timezone;
    form.calling_hours_start = c.calling_hours_start.slice(0, 5);
    form.calling_hours_end = c.calling_hours_end.slice(0, 5);
    form.calling_days = [...c.calling_days];
    step.value = 0;
    open.value = true;
};
const save = () =>
    form
        .transform((data) => ({
            ...data,
            phone_number_id:
                data.phone_number_id === 'auto' ? null : data.phone_number_id,
        }))
        .submit(
            editing.value ? 'put' : 'post',
            teamUrl(
                `/calling/campaigns${editing.value ? `/${editing.value.id}` : ''}`,
            ),
            {
                preserveScroll: true,
                onSuccess: () => {
                    open.value = false;
                    form.reset(
                        'name',
                        'brief',
                        'contact_list_ids',
                        'contact_ids',
                        'skip_other_campaigns',
                    );
                    pickedLists.value = [];
                    audience.value = null;
                },
            },
        );
const starting = ref<Row | null>(null);
// A draft is checked first; one that was only paused carries on.
const start = (c: Row) =>
    c.status === 'draft' ? (starting.value = c) : act(c, 'start');
const act = (c: Row, action: 'start' | 'pause') =>
    router.post(
        teamUrl(`/calling/campaigns/${c.id}/${action}`),
        {},
        { preserveScroll: true },
    );
let refresh: ReturnType<typeof setInterval>;
onMounted(
    () =>
        (refresh = setInterval(() => {
            if (
                props.campaigns.some((c) => c.status === 'running') &&
                !open.value
            ) {
                router.reload({ only: ['campaigns', 'stalled'] });
            }
        }, 5000)),
);
onBeforeUnmount(() => clearInterval(refresh));
const progress = (c: Row) =>
    c.total ? Math.round((c.completed / c.total) * 100) : 0;
// The width of one part of the progress bar, as a share of everyone in the campaign.
const share = (c: Row, count: number) =>
    c.total ? Math.min(100, (count / c.total) * 100) : 0;
</script>

<template>
    <Head title="Campaigns" />
    <div class="flex flex-1 flex-col gap-6 p-6">
        <PageHeader
            title="Campaigns"
            description="Call a list on a schedule, with retries and safe limits."
        >
            <Button
                v-if="agents.length"
                variant="outline"
                class="rounded-full"
                @click="test()"
                ><Phone />Test call</Button
            >
            <Button
                v-if="campaigns.length"
                class="rounded-full shadow-xs"
                @click="startNew"
                ><Plus />New campaign</Button
            >
        </PageHeader>

        <BackgroundStopped
            v-if="stalled && campaigns.some((c) => c.status === 'running')"
            v-bind="stalled"
        />

        <EmptyState
            v-if="!campaigns.length"
            title="No campaigns yet"
            :description="
                !agents.length
                    ? 'First, set your agent live: open AI Agents and press Go live.'
                    : !contactCount
                      ? 'Next, add the people your agent should call.'
                      : 'A campaign calls your contacts for you.'
            "
        >
            <Button v-if="!agents.length" as-child class="rounded-full"
                ><Link :href="teamUrl('/calling/agents')"
                    ><Bot />Go to AI Agents</Link
                ></Button
            >
            <Button v-else-if="!contactCount" as-child class="rounded-full"
                ><Link :href="teamUrl('/calling/contacts')"
                    ><UserPlus />Add contacts</Link
                ></Button
            >
            <Button v-else class="rounded-full" @click="startNew"
                ><Plus />New campaign</Button
            >
        </EmptyState>
        <div v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <div
                v-for="(c, i) in campaigns"
                :key="c.id"
                class="flex animate-rise flex-col gap-3 surface surface-hover p-4"
                :class="c.status === 'running' && 'border-emerald-500/40'"
                :style="{ '--i': i }"
            >
                <div class="flex items-center gap-3">
                    <span class="relative shrink-0">
                        <AgentAvatar
                            :template="c.agent?.use_case"
                            class="size-10 !ring-0"
                        />
                        <span
                            v-if="c.status === 'running' && !stalled"
                            class="absolute -right-0.5 -bottom-0.5 size-3 animate-live rounded-full border-2 border-card bg-emerald-500"
                        />
                    </span>
                    <div class="min-w-0 flex-1">
                        <Link
                            :href="teamUrl(`/calling/campaigns/${c.id}`)"
                            class="block truncate font-semibold tracking-tight hover:text-primary"
                            title="See who is being called and what happened"
                            >{{ c.name }}</Link
                        >
                        <p
                            class="truncate text-xs text-muted-foreground"
                            :title="c.timezone"
                        >
                            {{ c.agent?.name }} · {{ c.calling_hours_start }}–{{
                                c.calling_hours_end
                            }}
                        </p>
                    </div>
                    <span
                        v-if="c.status === 'running' && stalled"
                        class="rounded-full bg-amber-500/15 px-2.5 py-1 text-xs font-medium text-amber-800 dark:text-amber-200"
                        >Waiting</span
                    >
                    <span
                        v-else-if="c.status === 'running'"
                        class="inline-flex items-center gap-1.5 rounded-full bg-emerald-500/12 px-2.5 py-1 text-xs font-medium text-emerald-700 dark:text-emerald-300"
                    >
                        <span
                            class="flex h-3 items-end gap-0.5"
                            aria-hidden="true"
                        >
                            <span
                                v-for="n in 4"
                                :key="n"
                                class="h-full w-0.5 animate-equalize rounded-full bg-current"
                                :style="{ animationDelay: `${n * -0.23}s` }"
                            />
                        </span>
                        Running
                    </span>
                    <StatusBadge v-else :status="c.status" />
                </div>

                <div>
                    <div class="flex items-baseline justify-between text-xs">
                        <span class="text-muted-foreground"
                            >{{ c.completed }} of {{ c.total }} done</span
                        >
                        <span class="font-semibold tabular-nums"
                            >{{ progress(c) }}%</span
                        >
                    </div>
                    <div
                        class="relative mt-1.5 flex h-1.5 overflow-hidden rounded-full bg-muted"
                    >
                        <div
                            class="bg-emerald-500 transition-all duration-700"
                            :style="{ width: `${share(c, c.completed)}%` }"
                        />
                        <div
                            class="animate-pulse bg-sky-500 transition-all duration-700"
                            :style="{ width: `${share(c, c.calling)}%` }"
                        />
                        <div
                            class="bg-amber-400 transition-all duration-700"
                            :style="{ width: `${share(c, c.retrying)}%` }"
                        />
                        <span
                            v-if="c.status === 'running'"
                            class="absolute inset-y-0 left-0 w-1/3 animate-sweep rounded-full bg-gradient-to-r from-transparent via-emerald-500/50 to-transparent motion-reduce:hidden"
                        />
                    </div>
                </div>

                <dl class="flex flex-wrap gap-x-4 gap-y-1 text-xs">
                    <div class="flex items-center gap-1.5">
                        <span class="size-2 rounded-full bg-sky-500" />
                        <dd class="font-semibold">{{ c.calling }}</dd>
                        <dt class="text-muted-foreground">calling now</dt>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span class="size-2 rounded-full bg-amber-400" />
                        <dd class="font-semibold">{{ c.retrying }}</dd>
                        <dt class="text-muted-foreground">to retry</dt>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span
                            class="size-2 rounded-full bg-muted-foreground/40"
                        />
                        <dd class="font-semibold">
                            {{ c.pending - c.retrying }}
                        </dd>
                        <dt class="text-muted-foreground">not called yet</dt>
                    </div>
                </dl>

                <div class="flex items-center gap-1 border-t pt-3">
                    <Button
                        v-if="
                            c.status !== 'running' && c.status !== 'completed'
                        "
                        size="sm"
                        class="rounded-full"
                        @click="start(c)"
                        ><Play />Start</Button
                    >
                    <Button
                        v-else-if="c.status === 'running'"
                        size="sm"
                        variant="outline"
                        class="rounded-full"
                        @click="act(c, 'pause')"
                        ><Pause />Pause</Button
                    >
                    <Button
                        v-if="c.status === 'draft'"
                        size="sm"
                        variant="ghost"
                        class="rounded-full"
                        @click="edit(c)"
                        ><Pencil />Edit</Button
                    >
                    <Button
                        v-else
                        as-child
                        size="sm"
                        variant="ghost"
                        class="rounded-full"
                        ><Link
                            :href="teamUrl(`/calling/calls?campaign=${c.id}`)"
                            ><PhoneCall />Calls</Link
                        ></Button
                    >
                    <Button
                        v-if="agents.some((a) => a.id === c.agent_id)"
                        size="sm"
                        variant="ghost"
                        class="rounded-full"
                        @click="test(c)"
                        ><Phone />Test</Button
                    >
                    <Link
                        :href="teamUrl(`/calling/campaigns/${c.id}`)"
                        class="ml-auto text-xs font-medium whitespace-nowrap text-primary hover:underline"
                        >Details →</Link
                    >
                </div>
            </div>
        </div>

        <TestCallModal
            :agent="testing"
            :agents="agents"
            :numbers="numbers"
            :number-id="testLine"
            :contacts="contacts"
            :saved-number="testNumber"
            @close="testing = null"
        />

        <StartCampaignModal
            v-if="starting"
            :open="true"
            :campaign="starting"
            @update:open="starting = null"
        />

        <AppModal
            v-model:open="open"
            :title="editing ? 'Edit draft' : 'New campaign'"
            description="It is saved as a draft. Nothing is called until you press Start."
            wide
        >
            <ol class="mb-5 flex gap-2">
                <li v-for="(n, i) in stepNames" :key="n" class="flex-1">
                    <div
                        class="h-1.5 rounded-full transition-colors duration-300"
                        :class="i <= step ? 'bg-primary' : 'bg-muted'"
                    />
                    <span
                        class="mt-1 block text-xs"
                        :class="
                            i === step
                                ? 'font-semibold'
                                : 'text-muted-foreground'
                        "
                        >{{ n }}</span
                    >
                </li>
            </ol>
            <ul v-if="errors.length" class="mb-3 text-sm text-destructive">
                <li v-for="e in errors" :key="e">{{ e }}</li>
            </ul>

            <div
                v-if="step === 0"
                class="grid animate-rise gap-4 sm:grid-cols-2"
            >
                <div class="grid gap-2 sm:col-span-2">
                    <Label>Campaign name</Label
                    ><Input
                        v-model="form.name"
                        placeholder="December follow-ups"
                    />
                </div>
                <div
                    class="grid gap-2"
                    :class="{ 'sm:col-span-2': !canPickLine }"
                >
                    <Label>Agent (live ones only)</Label
                    ><SelectField
                        v-model="form.agent_id"
                        :options="agentOptions"
                        placeholder="Choose an agent"
                    />
                </div>
                <div v-if="canPickLine" class="grid gap-2">
                    <Label>Call from</Label
                    ><SelectField
                        v-model="form.phone_number_id"
                        :options="numberOptions"
                        placeholder="Automatic"
                    />
                </div>
                <div class="grid gap-2 sm:col-span-2">
                    <Label for="campaign-brief"
                        >What are these calls for?
                        <span class="font-normal text-muted-foreground"
                            >(optional)</span
                        ></Label
                    >
                    <div class="flex flex-wrap gap-1.5">
                        <Button
                            v-for="g in goals"
                            :key="g.id"
                            type="button"
                            size="sm"
                            class="rounded-full"
                            :variant="
                                form.brief === g.brief ? 'default' : 'outline'
                            "
                            :aria-pressed="form.brief === g.brief"
                            @click="
                                form.brief =
                                    form.brief === g.brief ? '' : g.brief
                            "
                            >{{ g.label }}</Button
                        >
                    </div>
                    <textarea
                        id="campaign-brief"
                        v-model="form.brief"
                        rows="3"
                        maxlength="1000"
                        class="w-full rounded-md border border-input bg-card px-3 py-2 text-sm shadow-xs outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        placeholder="Pick one above to start from, or say it in your own words. Your agent is told this on every call."
                    />
                </div>
                <div v-if="!numbers.length" class="grid gap-2">
                    <p class="text-sm text-muted-foreground">
                        Calling is not switched on yet. Please check back soon.
                    </p>
                </div>
            </div>
            <div v-else-if="step === 1" class="grid animate-rise gap-4">
                <div class="grid gap-2">
                    <Label>{{
                        editing?.total
                            ? `${editing.total} already in it. Add more?`
                            : 'Who should it call?'
                    }}</Label>
                    <p class="text-sm text-muted-foreground">
                        Choose one or more lists. Nobody is called unless you
                        pick them here or add them later.
                    </p>
                    <div v-if="listCount" class="grid gap-2">
                        <div
                            v-if="pickedLists.length"
                            class="flex flex-wrap gap-1.5"
                        >
                            <button
                                v-for="l in pickedLists"
                                :key="l.id"
                                type="button"
                                class="inline-flex items-center gap-1 rounded-full bg-primary px-3 py-1 text-sm text-primary-foreground"
                                :title="`Take ${l.name} out`"
                                @click="toggleList(l)"
                            >
                                {{ l.name }} · {{ l.contacts_count }}
                                <X class="size-3.5" />
                            </button>
                        </div>
                        <Input
                            v-model="listSearch"
                            type="search"
                            placeholder="Search your lists"
                        />
                        <ul class="divide-y rounded-xl border text-sm">
                            <li
                                v-if="!shownLists.length"
                                class="px-3 py-4 text-center text-muted-foreground"
                            >
                                No list matches that.
                            </li>
                            <li v-for="l in shownLists" :key="l.id">
                                <label
                                    class="flex cursor-pointer items-center gap-3 px-3 py-2 hover:bg-accent/40"
                                >
                                    <input
                                        type="checkbox"
                                        class="size-4 accent-primary"
                                        :checked="
                                            form.contact_list_ids.includes(l.id)
                                        "
                                        @change="toggleList(l)"
                                    />
                                    <span class="min-w-0 flex-1 truncate">{{
                                        l.name
                                    }}</span>
                                    <span class="text-muted-foreground"
                                        >{{ l.contacts_count }}
                                        {{
                                            l.contacts_count === 1
                                                ? 'person'
                                                : 'people'
                                        }}</span
                                    >
                                </label>
                            </li>
                        </ul>
                        <SimplePager
                            :page="listPage"
                            :last-page="listLastPage"
                            @go="goListPage"
                        />
                    </div>
                    <p v-else class="text-sm">
                        You have no lists yet.
                        <Link
                            :href="teamUrl('/calling/contacts')"
                            class="font-medium text-primary underline-offset-4 hover:underline"
                            >Make one on the Contacts page</Link
                        >, or pick people below.
                    </p>
                </div>
                <details class="rounded-xl border p-3">
                    <summary class="cursor-pointer text-sm font-medium">
                        Or pick people one by one
                        <span
                            v-if="form.contact_ids.length"
                            class="text-muted-foreground"
                            >({{ form.contact_ids.length }} picked)</span
                        >
                    </summary>
                    <Input
                        v-model="finding"
                        type="search"
                        placeholder="Search name or number"
                        class="mt-3"
                    />
                    <ul class="mt-2 max-h-48 divide-y overflow-y-auto text-sm">
                        <li v-for="p in shownPeople" :key="p.id">
                            <label class="flex items-center gap-2 py-1.5">
                                <input
                                    type="checkbox"
                                    class="size-4 accent-primary"
                                    :checked="form.contact_ids.includes(p.id)"
                                    @change="toggleOne(p.id)"
                                />
                                <span class="min-w-0 flex-1 truncate">{{
                                    p.name ?? p.phone_e164
                                }}</span>
                                <span
                                    v-if="p.name"
                                    class="text-muted-foreground tabular-nums"
                                    >{{ p.phone_e164 }}</span
                                >
                            </label>
                        </li>
                    </ul>
                </details>
                <label class="flex items-start gap-3 rounded-xl border p-3">
                    <Toggle v-model="form.skip_other_campaigns" />
                    <span class="text-sm">
                        <span class="block font-medium"
                            >Leave out people in another campaign</span
                        >
                        <span class="text-muted-foreground"
                            >Skips anyone in a campaign that is not finished
                            yet. When off, each campaign calls them, but never
                            both at the same time.</span
                        >
                    </span>
                </label>
                <p
                    class="rounded-xl bg-muted/60 p-3 text-sm"
                    aria-live="polite"
                >
                    <template v-if="audience">
                        <strong>{{ audience.will_call }}</strong>
                        {{ audience.will_call === 1 ? 'person' : 'people' }}
                        will be called<template v-if="audience.skipped">
                            · {{ audience.skipped }} left out (do not call or
                            opted out)</template
                        ><template v-if="audience.elsewhere">
                            · {{ audience.elsewhere }} left out (in another
                            campaign)</template
                        >.
                        <template v-if="audience.cost_cents"
                            >About {{ money(audience.cost_cents) }} of call
                            credit.</template
                        >
                    </template>
                    <template v-else>{{
                        editing
                            ? 'Nobody new picked. Those already in it stay.'
                            : 'Nobody picked yet. You can still save the draft and add people later with Edit.'
                    }}</template>
                </p>
            </div>
            <div v-else class="grid animate-rise gap-4 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label>Calling hours start</Label
                    ><TimeSelect v-model="form.calling_hours_start" />
                </div>
                <div class="grid gap-2">
                    <Label>Calling hours end</Label
                    ><TimeSelect v-model="form.calling_hours_end" />
                </div>
                <div class="grid gap-2 sm:col-span-2">
                    <Label>Calling days</Label>
                    <div class="flex flex-wrap gap-1.5">
                        <Button
                            v-for="[n, label] in days"
                            :key="n"
                            type="button"
                            size="sm"
                            class="rounded-full"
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
                <div class="grid gap-2 sm:col-span-2">
                    <Label>Time zone for daily limits</Label
                    ><TimezoneSelect v-model="form.timezone" />
                </div>
                <p class="text-sm text-muted-foreground sm:col-span-2">
                    How fast it calls, and how many times it tries each person,
                    is set for your account, so you do not need to choose.
                </p>
            </div>
            <template #footer>
                <Button
                    v-if="step > 0"
                    variant="ghost"
                    class="mr-auto"
                    @click="step--"
                    >Back</Button
                >
                <Button
                    v-if="step < 2"
                    class="rounded-full"
                    :disabled="step === 0 && !basicsReady"
                    @click="step++"
                    >Next</Button
                >
                <Button
                    v-else
                    class="rounded-full"
                    :disabled="form.processing || !basicsReady"
                    @click="save"
                    >{{ editing ? 'Save draft' : 'Create campaign' }}</Button
                >
            </template>
        </AppModal>
    </div>
</template>
