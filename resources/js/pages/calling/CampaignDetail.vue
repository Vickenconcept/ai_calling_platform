<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ChevronRight,
    Clock,
    Download,
    FolderPlus,
    Pause,
    Phone,
    PhoneCall,
    Play,
    Repeat,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import AppModal from '@/components/calling/AppModal.vue';
import BackgroundStopped from '@/components/calling/BackgroundStopped.vue';
import InitialsAvatar from '@/components/calling/InitialsAvatar.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import SearchSelect from '@/components/calling/SearchSelect.vue';
import SimplePager from '@/components/calling/SimplePager.vue';
import StartCampaignModal from '@/components/calling/StartCampaignModal.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTeamUrl } from '@/composables/useTeamUrl';
import type { Paginated } from '@/types';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Campaigns', href: '#' }] },
});

type Person = {
    id: number;
    name: string | null;
    phone: string | null;
    status: string;
    skip_reason: string | null;
    attempts: number;
    last_outcome: string | null;
    no_timezone: boolean;
    next_attempt_at: string | null;
    call: {
        id: number;
        status: string;
        outcome: string | null;
        duration_seconds: number | null;
    } | null;
};
const props = defineProps<{
    campaign: {
        id: number;
        name: string;
        status: string;
        agent: string | null;
        calling_hours_start: string;
        calling_hours_end: string;
        timezone: string;
        max_attempts: number;
        retry_interval_minutes: number;
        brief: string | null;
    };
    hold: { text: string; link: string | null; action: string | null } | null;
    stalled: { stopped: string | null; command: string | null } | null;
    summary: {
        total: number;
        calling: number;
        waiting: number;
        retrying: number;
        done: number;
        gave_up: number;
    };
    people: Paginated<Person>;
    result: string | null;
    search: string | null;
    results: Record<string, number>;
}>();
const { teamUrl } = useTeamUrl();

let timer: ReturnType<typeof setInterval>;
onMounted(
    () =>
        (timer = setInterval(
            () =>
                router.reload({
                    only: ['campaign', 'hold', 'stalled', 'summary', 'people'],
                }),
            4000,
        )),
);
onBeforeUnmount(() => clearInterval(timer));

const act = (action: 'start' | 'pause') =>
    router.post(
        teamUrl(`/calling/campaigns/${props.campaign.id}/${action}`),
        {},
        { preserveScroll: true },
    );
const starting = ref(false);
// A draft is checked first; one that was only paused carries on.
const start = () =>
    props.campaign.status === 'draft' ? (starting.value = true) : act('start');
const searching = ref(props.search ?? '');
/** The filters in use, so paging and the export follow what is on the page. */
const picked = () => ({
    ...(props.result ? { result: props.result } : {}),
    ...(props.search ? { q: props.search } : {}),
});
/** The file uses the same clock as this page. */
const tz = ref('');
onMounted(() => {
    tz.value = Intl.DateTimeFormat().resolvedOptions().timeZone;
});
const exportUrl = computed(() => {
    const text = new URLSearchParams({
        ...picked(),
        ...(tz.value ? { tz: tz.value } : {}),
    }).toString();

    return teamUrl(
        `/calling/campaigns/${props.campaign.id}/export${text ? `?${text}` : ''}`,
    );
});
const goTo = (page: number) =>
    router.get(
        teamUrl(`/calling/campaigns/${props.campaign.id}`),
        { ...picked(), page },
        { preserveScroll: true, preserveState: true },
    );

const filterNames: Record<string, string> = {
    unfinished: 'Still to call or retry',
    calling: 'On a call now',
    waiting: 'Not called yet',
    retrying: 'Will try again',
    done: 'Done',
    gave_up: 'Gave up or skipped',
    callback_requested: 'Asked for a callback',
    hung_up: 'Hung up early',
    no_answer: 'Did not pick up',
    voicemail: 'Went to voicemail',
    failed: 'Call did not connect',
    interested: 'Interested',
    appointment_booked: 'Booked an appointment',
    not_interested: 'Not interested',
    wrong_number: 'Wrong number',
    opted_out: 'Asked not to be called',
};
const filterGroups = computed(() => [
    {
        options: [
            { value: 'all', label: `Everyone · ${props.summary.total}` },
            ...Object.entries(filterNames)
                .filter(([key]) => props.results[key] || key === props.result)
                .map(([key, label]) => ({
                    value: key,
                    label: `${label} · ${props.results[key] ?? 0}`,
                })),
        ],
    },
]);
const show = (result: string | null, q: string) =>
    router.get(
        teamUrl(`/calling/campaigns/${props.campaign.id}`),
        { ...(result ? { result } : {}), ...(q ? { q } : {}) },
        { preserveScroll: true, preserveState: true },
    );
const filterBy = (value: string) =>
    show(value === 'all' ? null : value, props.search ?? '');

const saving = ref(false);
const saveForm = useForm({ name: '', result: '' });
const startSave = () => {
    saveForm.name = `${filterNames[props.result ?? ''] ?? 'People'} from ${props.campaign.name}`;
    saveForm.result = props.result ?? '';
    saving.value = true;
};
const makeList = () =>
    saveForm.post(
        teamUrl(`/calling/campaigns/${props.campaign.id}/save-list`),
        { preserveScroll: true, onSuccess: () => (saving.value = false) },
    );

const following = ref(false);
const followForm = useForm({ name: '', result: '' });
const runAgain = () => {
    followForm.name = `${props.campaign.name} again`;
    followForm.result = '';
    following.value = true;
};
const startFollowUp = () => {
    followForm.name = `${props.campaign.name} · ${filterNames[props.result ?? ''] ?? 'follow-up'}`;
    followForm.result = props.result ?? '';
    following.value = true;
};
const followCount = computed(() =>
    followForm.result ? props.people.total : props.summary.total,
);
const makeFollowUp = () =>
    followForm.post(
        teamUrl(`/calling/campaigns/${props.campaign.id}/follow-up`),
        { onSuccess: () => (following.value = false) },
    );

const outcomeText: Record<string, string> = {
    hung_up: 'hung up early',
    no_answer: 'did not pick up',
    voicemail: 'went to voicemail',
    failed: 'the call did not connect',
    callback_requested: 'asked to be called back',
    interested: 'were interested',
    not_interested: 'were not interested',
    appointment_booked: 'booked an appointment',
    opted_out: 'asked not to be called again',
    wrong_number: 'said it was the wrong number',
};
const skipText: Record<string, string> = {
    do_not_call: 'Marked do not call.',
    suppressed: 'On your do-not-call list.',
    opted_out: 'They asked not to be called.',
    invalid_number: 'Their phone number is not complete.',
    country_blocked: 'Their country is blocked in your settings.',
    country_not_allowed: 'Their country is not allowed in your settings.',
    number_cannot_reach_country: 'No line can call their country yet.',
    max_attempts: 'Already tried the most times allowed.',
    campaign_ended: 'The campaign ended before their turn.',
};
const at = (iso: string) =>
    new Date(iso).toLocaleTimeString('en', {
        hour: 'numeric',
        minute: '2-digit',
    });

/** What is happening with one person, in plain words. */
const story = (p: Person) => {
    const last = p.last_outcome ? (outcomeText[p.last_outcome] ?? '') : '';
    const of = `try ${p.attempts} of ${props.campaign.max_attempts}`;

    if (p.status === 'calling' || p.status === 'queued') {
        switch (p.call?.status) {
            case 'in_progress':
                return {
                    badge: 'in_progress',
                    label: 'On the call now',
                    note: '',
                };
            case 'completed':
            case 'failed':
                return {
                    badge: 'queued',
                    label: 'Call ended',
                    note: 'Getting the result.',
                };
            case 'dialing':
                return {
                    badge: 'dialing',
                    label: 'Ringing',
                    note: 'Calling them now.',
                };
            default:
                return {
                    badge: 'queued',
                    label: 'About to call',
                    note: 'They are next.',
                };
        }
    }

    if (p.status === 'completed') {
        return {
            badge: p.last_outcome ?? 'completed',
            label: 'Done',
            note: last ? `They ${last}.` : '',
        };
    }

    if (p.status === 'exhausted') {
        return {
            badge: 'exhausted',
            label: 'Gave up',
            note: `${last ? `Last time: ${last}. ` : ''}Tried ${p.attempts} times, the most allowed.`,
        };
    }

    if (p.status === 'skipped') {
        return {
            badge: 'skipped',
            label: 'Skipped',
            note: skipText[p.skip_reason ?? ''] ?? 'Left out of this campaign.',
        };
    }

    if (p.no_timezone) {
        return {
            badge: 'queued',
            label: 'Needs a time zone',
            note: 'We cannot tell the local time for this number, so it is not called. Set a time zone on the contact.',
        };
    }

    if (p.attempts === 0) {
        return {
            badge: 'queued',
            label: 'Waiting their turn',
            note: p.next_attempt_at
                ? `Not called yet. Next at ${at(p.next_attempt_at)}.`
                : 'Not called yet. Calls go out a few at a time.',
        };
    }

    return {
        badge: 'callback_requested',
        label: 'Will try again',
        note: `${last ? `${last.charAt(0).toUpperCase()}${last.slice(1)}. ` : ''}Next ${p.next_attempt_at ? `at ${at(p.next_attempt_at)}` : 'soon'} (${of}).`,
    };
};
const duration = (s: number | null) =>
    s ? `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}` : '';
const tiles = [
    ['calling', 'On a call now'],
    ['waiting', 'Not called yet'],
    ['retrying', 'Will try again'],
    ['done', 'Done'],
    ['gave_up', 'Gave up'],
] as const;
</script>

<template>
    <Head :title="campaign.name" />
    <div class="flex flex-1 flex-col gap-6 p-6">
        <Link
            :href="teamUrl('/calling/campaigns')"
            class="inline-flex w-fit items-center gap-1.5 text-sm text-muted-foreground transition-colors hover:text-foreground"
            ><ArrowLeft class="size-4" />All campaigns</Link
        >
        <PageHeader
            :title="campaign.name"
            :description="`${campaign.agent ?? 'Your agent'} · ${campaign.calling_hours_start}–${campaign.calling_hours_end} ${campaign.timezone}`"
        >
            <StatusBadge :status="campaign.status" />
            <Button
                v-if="campaign.status === 'running'"
                variant="outline"
                class="rounded-full"
                @click="act('pause')"
                ><Pause />Pause</Button
            >
            <Button
                v-else-if="campaign.status !== 'completed'"
                class="rounded-full"
                @click="start"
                ><Play />Start</Button
            >
            <Button v-else class="rounded-full" @click="runAgain"
                ><Repeat />Run again</Button
            >
            <Button as-child variant="outline" class="rounded-full"
                ><Link :href="teamUrl(`/calling/calls?campaign=${campaign.id}`)"
                    ><PhoneCall />Call history</Link
                ></Button
            >
        </PageHeader>
        <StartCampaignModal
            v-if="starting"
            v-model:open="starting"
            :campaign="campaign"
        />
        <p v-if="campaign.brief" class="surface p-4 text-sm">
            <span class="font-semibold">What these calls are for:</span>
            {{ campaign.brief }}
        </p>

        <BackgroundStopped
            v-if="stalled && campaign.status === 'running'"
            v-bind="stalled"
        />
        <div
            v-else-if="hold"
            role="status"
            class="flex animate-rise flex-wrap items-center gap-3 rounded-2xl border border-amber-500/40 bg-amber-500/10 px-4 py-3 text-sm"
        >
            <Clock class="size-4 shrink-0 text-amber-600 dark:text-amber-300" />
            <p class="min-w-0 flex-1">
                <span class="font-semibold">Waiting.</span> {{ hold.text }}
            </p>
            <Button
                v-if="hold.link"
                as-child
                size="sm"
                variant="outline"
                class="rounded-full"
                ><Link :href="teamUrl(hold.link)">{{
                    hold.action
                }}</Link></Button
            >
        </div>

        <div class="grid grid-cols-2 gap-3 md:grid-cols-5">
            <button
                v-for="[key, label] in tiles"
                :key="key"
                type="button"
                class="surface surface-hover p-4 text-left"
                :class="
                    result === key
                        ? 'ring-2 ring-primary'
                        : key === 'calling' && summary.calling
                          ? 'ring-2 ring-sky-400/50'
                          : ''
                "
                :aria-pressed="result === key"
                :title="
                    result === key ? 'Show everyone' : 'Show only these people'
                "
                @click="filterBy(result === key ? 'all' : key)"
            >
                <p class="text-sm text-muted-foreground">{{ label }}</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums">
                    {{ summary[key] }}
                    <span class="text-sm font-normal text-muted-foreground"
                        >/ {{ summary.total }}</span
                    >
                </p>
            </button>
        </div>
        <p
            class="-mt-3 flex items-center gap-1.5 text-sm text-muted-foreground"
        >
            <Clock class="size-3.5" />Someone who does not pick up is tried
            again every {{ campaign.retry_interval_minutes }} minutes, up to
            {{ campaign.max_attempts }} times. This page updates by itself.
        </p>

        <div class="flex flex-wrap items-center gap-3">
            <div class="w-72 max-w-full">
                <SearchSelect
                    :model-value="result ?? 'all'"
                    :groups="filterGroups"
                    placeholder="Show everyone"
                    search-placeholder="Filter by what happened"
                    @update:model-value="filterBy"
                />
            </div>
            <form
                class="w-full sm:w-64"
                @submit.prevent="show(result, searching.trim())"
            >
                <Input
                    v-model="searching"
                    type="search"
                    maxlength="80"
                    aria-label="Search by name or number"
                    placeholder="Name or number, then Enter"
                />
            </form>
            <Button
                v-if="people.total"
                as-child
                variant="outline"
                class="rounded-full"
                ><a :href="exportUrl" download><Download />Export</a></Button
            >
            <Button
                v-if="result && !search && people.total"
                variant="outline"
                class="rounded-full"
                @click="startSave"
                ><FolderPlus />Save as a list</Button
            >
            <Button
                v-if="result && !search && people.total"
                class="rounded-full"
                @click="startFollowUp"
                ><Repeat />Call these {{ people.total }} again in a new
                campaign</Button
            >
        </div>

        <div class="animate-rise surface">
            <p
                v-if="!people.data.length"
                class="p-8 text-center text-sm text-muted-foreground"
            >
                Nobody here.
            </p>
            <ul class="divide-y">
                <li v-for="p in people.data" :key="p.id">
                    <component
                        :is="p.call ? Link : 'div'"
                        :href="
                            p.call
                                ? teamUrl(`/calling/calls/${p.call.id}`)
                                : undefined
                        "
                        class="flex items-center gap-3 px-4 py-3 sm:px-5"
                        :class="
                            p.call ? 'transition-colors hover:bg-accent/40' : ''
                        "
                    >
                        <InitialsAvatar :name="p.name ?? p.phone ?? '?'" />
                        <span class="min-w-0 flex-1">
                            <span class="block truncate font-medium">{{
                                p.name ?? p.phone
                            }}</span>
                            <span
                                class="block truncate text-sm text-muted-foreground"
                                >{{ story(p).note
                                }}<template v-if="p.call?.duration_seconds">
                                    · last call
                                    {{
                                        duration(p.call.duration_seconds)
                                    }}</template
                                ></span
                            >
                        </span>
                        <StatusBadge
                            :status="story(p).badge"
                            :label="story(p).label"
                        />
                        <ChevronRight
                            v-if="p.call"
                            class="size-4 shrink-0 text-muted-foreground"
                        />
                        <Phone v-else class="size-4 shrink-0 opacity-0" />
                    </component>
                </li>
            </ul>
            <SimplePager
                :page="people.current_page"
                :last-page="people.last_page"
                @go="goTo"
            />
        </div>

        <AppModal
            v-model:open="saving"
            title="Save these people as a list"
            description="Keep them together so you can pick the list for any campaign later. They are not removed from their other lists."
        >
            <form id="save-form" class="grid gap-3" @submit.prevent="makeList">
                <Label for="save-name">List name</Label>
                <Input
                    id="save-name"
                    v-model="saveForm.name"
                    placeholder="e.g. Callbacks from May"
                    required
                />
                <p v-if="saveForm.errors.name" class="text-sm text-destructive">
                    {{ saveForm.errors.name }}
                </p>
            </form>
            <template #footer>
                <Button variant="ghost" @click="saving = false">Cancel</Button>
                <Button
                    type="submit"
                    form="save-form"
                    class="rounded-full"
                    :disabled="!saveForm.name || saveForm.processing"
                    >Save list</Button
                >
            </template>
        </AppModal>

        <AppModal
            v-model:open="following"
            title="Call these people again"
            description="This makes a new draft campaign with the same agent, hours and days. This campaign stays as it is, as your record. Your agent remembers the earlier conversation on each call."
        >
            <form
                id="follow-form"
                class="grid gap-3"
                @submit.prevent="makeFollowUp"
            >
                <Label for="follow-name">Name of the new campaign</Label>
                <Input
                    id="follow-name"
                    v-model="followForm.name"
                    placeholder="e.g. May callbacks"
                    required
                />
                <p class="text-sm text-muted-foreground">
                    {{ followCount }}
                    {{ followCount === 1 ? 'person' : 'people' }} ·
                    {{ filterNames[followForm.result] ?? 'Everyone' }}. Anyone
                    marked do not call is left out. Nothing is called until you
                    press Start.
                </p>
            </form>
            <template #footer>
                <Button variant="ghost" @click="following = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="follow-form"
                    class="rounded-full"
                    :disabled="!followForm.name || followForm.processing"
                    >Make the campaign</Button
                >
            </template>
        </AppModal>
    </div>
</template>
