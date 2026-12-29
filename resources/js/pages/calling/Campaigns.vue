<script setup lang="ts">
import { Head, Link, router, useForm, useHttp } from '@inertiajs/vue3';
import { Bot, Clock, Pause, Phone, Play, Plus, UserPlus } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import AppModal from '@/components/calling/AppModal.vue';
import EmptyState from '@/components/calling/EmptyState.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import SelectField from '@/components/calling/SelectField.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
import TestCallModal from '@/components/calling/TestCallModal.vue';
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
    agent?: { name: string };
    total: number;
    pending: number;
    completed: number;
    calling_hours_start: string;
    calling_hours_end: string;
    timezone: string;
    agent_id: number;
    phone_number_id: number;
};
const props = defineProps<{
    campaigns: Row[];
    agents: { id: number; name: string }[];
    numbers: { id: number; e164: string; label: string | null }[];
    defaults: Record<string, string | number | number[]>;
    contactCount: number;
    contacts: { id: number; name: string | null }[];
    lists: { id: number; name: string; contacts_count: number }[];
    people: { id: number; name: string | null; phone_e164: string }[];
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
    phone_number_id: 'auto',
    timezone: info.value?.tz ?? String(d.timezone),
    calling_hours_start: String(d.calling_hours_start),
    calling_hours_end: String(d.calling_hours_end),
    calling_days: d.calling_days as number[],
    contact_list_ids: [] as number[],
    contact_ids: [] as number[],
});

const toggleList = (id: number) =>
    (form.contact_list_ids = form.contact_list_ids.includes(id)
        ? form.contact_list_ids.filter((x) => x !== id)
        : [...form.contact_list_ids, id]);
const toggleOne = (id: number) =>
    (form.contact_ids = form.contact_ids.includes(id)
        ? form.contact_ids.filter((x) => x !== id)
        : [...form.contact_ids, id]);
const finding = ref('');
const shownPeople = computed(() => {
    const q = finding.value.trim().toLowerCase();

    return props.people
        .filter(
            (p) =>
                !q ||
                (p.name ?? '').toLowerCase().includes(q) ||
                p.phone_e164.includes(q),
        )
        .slice(0, 50);
});

/** Who would be called, worked out by the server so it matches what is saved. */
const audience = ref<{ will_call: number; skipped: number } | null>(null);
const asking = useHttp({
    contact_list_ids: [] as number[],
    contact_ids: [] as number[],
});
let askTimer: ReturnType<typeof setTimeout> | undefined;
watch(
    () => [form.contact_list_ids, form.contact_ids],
    () => {
        clearTimeout(askTimer);

        if (!form.contact_list_ids.length && !form.contact_ids.length) {
            audience.value = null;

            return;
        }

        askTimer = setTimeout(async () => {
            asking.contact_list_ids = form.contact_list_ids;
            asking.contact_ids = form.contact_ids;

            try {
                audience.value = (await asking.post(
                    teamUrl('/calling/campaigns/audience'),
                )) as { will_call: number; skipped: number };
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
const numberOptions = computed(() => [
    { value: 'auto', label: 'Automatic' },
    ...props.numbers.map((n) => ({
        value: String(n.id),
        label: n.label ? `${n.label} (${n.e164})` : n.e164,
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

const startNew = () => {
    step.value = 0;
    open.value = true;
};
const create = () =>
    form
        .transform((data) => ({
            ...data,
            phone_number_id:
                data.phone_number_id === 'auto' ? null : data.phone_number_id,
        }))
        .post(teamUrl('/calling/campaigns'), {
            preserveScroll: true,
            onSuccess: () => {
                open.value = false;
                form.reset('name', 'contact_list_ids', 'contact_ids');
                audience.value = null;
            },
        });
const act = (c: Row, action: 'start' | 'pause') =>
    router.post(
        teamUrl(`/calling/campaigns/${c.id}/${action}`),
        {},
        { preserveScroll: true },
    );
const progress = (c: Row) =>
    c.total ? Math.round((c.completed / c.total) * 100) : 0;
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
                class="rounded-full shadow-lg shadow-primary/30"
                @click="startNew"
                ><Plus />New campaign</Button
            >
        </PageHeader>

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
        <div v-else class="grid gap-4 md:grid-cols-2">
            <div
                v-for="(c, i) in campaigns"
                :key="c.id"
                class="surface-hover animate-rise surface p-6"
                :style="{ '--i': i }"
            >
                <div class="flex items-start justify-between">
                    <div class="text-lg font-semibold">{{ c.name }}</div>
                    <StatusBadge :status="c.status" />
                </div>
                <p
                    class="mt-1 flex items-center gap-1.5 text-sm text-muted-foreground"
                >
                    <Clock class="size-3.5" />{{ c.agent?.name }} ·
                    {{ c.calling_hours_start }}–{{ c.calling_hours_end }}
                    {{ c.timezone }}
                </p>
                <div class="mt-4 h-2 overflow-hidden rounded-full bg-muted">
                    <div
                        class="h-full rounded-full bg-gradient-to-r from-sky-400 to-indigo-500 transition-all duration-700"
                        :style="{ width: `${progress(c)}%` }"
                    />
                </div>
                <div
                    class="mt-2 flex justify-between text-sm text-muted-foreground"
                >
                    <span>{{ c.completed }} / {{ c.total }} done</span
                    ><span>{{ c.pending }} waiting</span>
                </div>
                <div class="mt-4 flex gap-2">
                    <Button
                        v-if="c.status !== 'running'"
                        size="sm"
                        class="rounded-full"
                        @click="act(c, 'start')"
                        ><Play />Start</Button
                    >
                    <Button
                        v-else
                        size="sm"
                        variant="outline"
                        class="rounded-full"
                        @click="act(c, 'pause')"
                        ><Pause />Pause</Button
                    >
                    <Button
                        v-if="agents.some((a) => a.id === c.agent_id)"
                        size="sm"
                        variant="outline"
                        class="rounded-full"
                        @click="test(c)"
                        ><Phone />Test call</Button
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

        <AppModal
            v-model:open="open"
            title="New campaign"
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
                <div class="grid gap-2">
                    <Label>Agent (live ones only)</Label
                    ><SelectField
                        v-model="form.agent_id"
                        :options="agentOptions"
                        placeholder="Choose an agent"
                    />
                </div>
                <div v-if="numbers.length !== 1" class="grid gap-2">
                    <Label>Call from</Label
                    ><SelectField
                        v-if="numbers.length"
                        v-model="form.phone_number_id"
                        :options="numberOptions"
                        placeholder="Automatic"
                    />
                    <p v-else class="text-sm text-muted-foreground">
                        Calling is not switched on yet. Please check back soon.
                    </p>
                </div>
            </div>
            <div v-else-if="step === 1" class="grid animate-rise gap-4">
                <div class="grid gap-2">
                    <Label>Who should it call?</Label>
                    <p class="text-sm text-muted-foreground">
                        Choose one or more lists. Nobody is called unless you
                        pick them here or add them later.
                    </p>
                    <div v-if="lists.length" class="flex flex-wrap gap-2">
                        <button
                            v-for="l in lists"
                            :key="l.id"
                            type="button"
                            class="rounded-full border px-3.5 py-1.5 text-sm transition-colors"
                            :class="
                                form.contact_list_ids.includes(l.id)
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'bg-card hover:bg-accent'
                            "
                            :aria-pressed="form.contact_list_ids.includes(l.id)"
                            @click="toggleList(l.id)"
                        >
                            {{ l.name }} · {{ l.contacts_count }}
                        </button>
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
                <details v-if="people.length" class="rounded-xl border p-3">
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
                        >.
                    </template>
                    <template v-else
                        >Nobody picked yet. You can still make the campaign and
                        add people later.</template
                    >
                </p>
            </div>
            <div v-else class="grid animate-rise gap-4 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label>Calling hours start</Label
                    ><Input v-model="form.calling_hours_start" type="time" />
                </div>
                <div class="grid gap-2">
                    <Label>Calling hours end</Label
                    ><Input v-model="form.calling_hours_end" type="time" />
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
                    ><Input v-model="form.timezone" />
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
                    @click="create"
                    >Create campaign</Button
                >
            </template>
        </AppModal>
    </div>
</template>
