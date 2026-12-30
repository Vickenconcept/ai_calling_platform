<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ChevronRight, Download, PhoneCall, X } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import EmptyState from '@/components/calling/EmptyState.vue';
import InitialsAvatar from '@/components/calling/InitialsAvatar.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import SectionTabs from '@/components/calling/SectionTabs.vue';
import SelectField from '@/components/calling/SelectField.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useCallingNav } from '@/composables/useCallingNav';
import { useTeamUrl } from '@/composables/useTeamUrl';
import type { CallRow, Paginated } from '@/types';

defineOptions({ layout: { breadcrumbs: [{ title: 'Calls', href: '#' }] } });
const props = defineProps<{
    calls: Paginated<CallRow>;
    campaign: { id: number; name: string } | null;
    filters: {
        campaign: number | null;
        show: 'waiting' | 'callbacks' | 'missed' | 'incoming' | null;
        result: string | null;
        days: number | null;
        q: string | null;
    };
    results: { value: string; label: string }[];
    counts: {
        waiting: number;
        incoming: number;
        callbacks: number;
        missed: number;
    };
}>();
const { callTabs } = useCallingNav();
const { teamUrl } = useTeamUrl();
const duration = (s: number | null) =>
    s ? `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}` : '';
const when = (iso: string) =>
    new Date(iso).toLocaleString('en', {
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    });
type Change = Record<string, string | number | null>;
/** The page's filters with a change made to them, without the empty ones. */
const query = (change: Change = {}) =>
    Object.fromEntries(
        Object.entries({ ...props.filters, ...change } as Change).filter(
            ([, v]) => v !== null && v !== '',
        ),
    ) as Record<string, string | number>;
const go = (change: Change) =>
    router.get(teamUrl('/calling/calls'), query(change), {
        preserveScroll: true,
        preserveState: true,
    });
const linkTo = (path: string, change: Change = {}) => {
    const text = new URLSearchParams(
        Object.entries(query(change)).map(([k, v]) => [k, String(v)]),
    ).toString();

    return teamUrl(path + (text ? `?${text}` : ''));
};
/** The file uses the same clock as this page. */
const tz = ref<string | null>(null);
onMounted(() => {
    tz.value = Intl.DateTimeFormat().resolvedOptions().timeZone;
});
const search = ref(props.filters.q ?? '');
const narrowed = computed(
    () => !!(props.filters.result || props.filters.days || props.filters.q),
);
const clear = () => {
    search.value = '';
    go({ result: null, days: null, q: null });
};
const kinds = computed(
    () =>
        [
            { key: null, label: 'All' },
            { key: 'waiting', label: `Needs you · ${props.counts.waiting}` },
            { key: 'incoming', label: `Incoming · ${props.counts.incoming}` },
            {
                key: 'callbacks',
                label: `Callbacks · ${props.counts.callbacks}`,
            },
            { key: 'missed', label: `Missed · ${props.counts.missed}` },
        ] as const,
);
/** Asked for a person, and nobody on the team has dealt with it. */
const waiting = (c: CallRow) =>
    !c.is_test &&
    !c.handled_at &&
    (c.urgent || c.outcome === 'callback_requested') &&
    Date.now() - Date.parse(c.created_at) < 30 * 24 * 60 * 60 * 1000;
const kindOf = (c: CallRow) =>
    c.direction === 'inbound' && c.outcome === 'no_answer'
        ? { badge: 'failed', label: 'Missed call' }
        : c.direction === 'inbound' && c.callback_of_call_id
          ? { badge: c.outcome ?? c.status, label: 'Called back' }
          : { badge: c.outcome ?? c.status, label: undefined };
</script>

<template>
    <Head title="Call history" />
    <div class="flex flex-1 flex-col gap-6 p-6">
        <PageHeader
            :title="campaign ? campaign.name : 'Calls'"
            :description="
                campaign
                    ? 'Finished calls from this campaign only.'
                    : 'Every finished call with its recording, transcript and summary.'
            "
        >
            <Button
                v-if="campaign"
                as-child
                variant="outline"
                class="rounded-full"
                ><Link :href="teamUrl('/calling/campaigns')"
                    >Back to campaigns</Link
                ></Button
            >
        </PageHeader>
        <div v-if="!campaign" class="flex flex-wrap items-center gap-3">
            <SectionTabs :tabs="callTabs" />
            <nav
                class="inline-flex gap-1 rounded-full border bg-card/70 p-1 shadow-sm"
            >
                <Link
                    v-for="f in kinds"
                    :key="f.label"
                    :href="linkTo('/calling/calls', { show: f.key })"
                    class="rounded-full px-3 py-1.5 text-xs font-medium whitespace-nowrap transition-all sm:text-sm"
                    :class="
                        filters.show === f.key
                            ? 'bg-primary text-primary-foreground shadow-xs'
                            : 'text-muted-foreground hover:bg-accent hover:text-foreground'
                    "
                    >{{ f.label }}</Link
                >
            </nav>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <form
                class="w-full sm:w-64"
                @submit.prevent="go({ q: search.trim() || null })"
            >
                <Input
                    v-model="search"
                    type="search"
                    maxlength="80"
                    aria-label="Search by name or number"
                    placeholder="Name or number, then Enter"
                />
            </form>
            <div class="w-[calc(50%-0.375rem)] sm:w-48">
                <SelectField
                    :model-value="filters.result ?? 'all'"
                    :options="[
                        { value: 'all', label: 'Any result' },
                        ...results,
                    ]"
                    @update:model-value="
                        (v) => go({ result: v === 'all' ? null : v })
                    "
                />
            </div>
            <div class="w-[calc(50%-0.375rem)] sm:w-40">
                <SelectField
                    :model-value="String(filters.days ?? 'all')"
                    :options="[
                        { value: 'all', label: 'Any time' },
                        { value: '1', label: 'Last 24 hours' },
                        { value: '7', label: 'Last 7 days' },
                        { value: '30', label: 'Last 30 days' },
                        { value: '90', label: 'Last 90 days' },
                    ]"
                    @update:model-value="
                        (v) => go({ days: v === 'all' ? null : Number(v) })
                    "
                />
            </div>
            <Button v-if="narrowed" variant="ghost" size="sm" @click="clear"
                ><X />Clear</Button
            >
            <span class="text-sm text-muted-foreground sm:ml-auto"
                >{{ calls.total.toLocaleString('en') }}
                {{ calls.total === 1 ? 'call' : 'calls' }}</span
            >
            <Button
                v-if="calls.total"
                as-child
                variant="outline"
                class="rounded-full"
                ><a :href="linkTo('/calling/calls/export', { tz })" download
                    ><Download />Export</a
                ></Button
            >
        </div>
        <EmptyState
            v-if="!calls.data.length && filters.show === 'waiting' && !narrowed"
            title="Nobody is waiting"
            description="When a caller asks for a person or something is urgent, it shows here until someone on your team handles it."
        />
        <EmptyState
            v-else-if="!calls.data.length && (narrowed || filters.show)"
            title="No calls match"
            description="Change or clear the filters to see more."
        />
        <EmptyState
            v-else-if="!calls.data.length"
            title="No finished calls yet"
            description="Each call lands here with its recording and summary."
        >
            <Button as-child class="rounded-full"
                ><Link :href="teamUrl('/calling/campaigns')"
                    ><PhoneCall />Start calling</Link
                ></Button
            >
        </EmptyState>
        <div v-else class="animate-rise surface">
            <ul class="divide-y">
                <li v-for="c in calls.data" :key="c.id">
                    <Link
                        :href="teamUrl(`/calling/calls/${c.id}`)"
                        class="flex items-center gap-3 px-4 py-3 transition-colors hover:bg-accent/40 sm:px-5"
                    >
                        <InitialsAvatar
                            :name="c.contact?.name ?? c.to_number"
                        />
                        <span class="min-w-0 flex-1">
                            <span class="block truncate font-medium"
                                >{{ c.contact?.name ?? c.to_number
                                }}<span
                                    v-if="c.is_test"
                                    class="ml-1 text-xs text-muted-foreground"
                                    >(test)</span
                                ><span
                                    v-if="waiting(c)"
                                    class="ml-2 rounded-full px-2 py-0.5 text-xs"
                                    :class="
                                        c.urgent
                                            ? 'bg-rose-600 text-white'
                                            : 'bg-amber-500/15 text-amber-800 dark:text-amber-200'
                                    "
                                    >{{
                                        c.urgent ? 'Urgent' : 'Needs you'
                                    }}</span
                                ></span
                            >
                            <span
                                class="block truncate text-sm text-muted-foreground"
                                >{{
                                    [
                                        c.direction === 'inbound'
                                            ? 'Incoming'
                                            : null,
                                        when(c.created_at),
                                        duration(c.duration_seconds),
                                        c.summary,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')
                                }}</span
                            >
                            <StatusBadge
                                class="mt-1 sm:!hidden"
                                :status="kindOf(c).badge"
                                :label="kindOf(c).label"
                            />
                        </span>
                        <StatusBadge
                            class="!hidden sm:!inline-flex"
                            :status="kindOf(c).badge"
                            :label="kindOf(c).label"
                        />
                        <ChevronRight
                            class="size-4 shrink-0 text-muted-foreground"
                        />
                    </Link>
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
                    @click="go({ page: calls.current_page - 1 })"
                    >Previous</Button
                >
                <span class="text-muted-foreground"
                    >{{ calls.current_page }} / {{ calls.last_page }}</span
                >
                <Button
                    size="sm"
                    variant="outline"
                    :disabled="calls.current_page >= calls.last_page"
                    @click="go({ page: calls.current_page + 1 })"
                    >Next</Button
                >
            </div>
        </div>
    </div>
</template>
