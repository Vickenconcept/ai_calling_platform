<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ChevronRight, PhoneCall } from '@lucide/vue';
import { computed } from 'vue';
import EmptyState from '@/components/calling/EmptyState.vue';
import InitialsAvatar from '@/components/calling/InitialsAvatar.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import SectionTabs from '@/components/calling/SectionTabs.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useCallingNav } from '@/composables/useCallingNav';
import { useTeamUrl } from '@/composables/useTeamUrl';
import type { CallRow, Paginated } from '@/types';

defineOptions({ layout: { breadcrumbs: [{ title: 'Calls', href: '#' }] } });
const props = defineProps<{
    calls: Paginated<CallRow>;
    campaign: { id: number; name: string } | null;
    show: 'callbacks' | 'missed' | 'incoming' | null;
    counts: { incoming: number; callbacks: number; missed: number };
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
const query = (extra: Record<string, string | number> = {}) => ({
    ...(props.campaign ? { campaign: props.campaign.id } : {}),
    ...(props.show ? { show: props.show } : {}),
    ...extra,
});
const goTo = (page: number) =>
    router.get(teamUrl('/calling/calls'), query({ page }));
const filters = computed(
    () =>
        [
            { key: null, label: 'All' },
            { key: 'incoming', label: `Incoming · ${props.counts.incoming}` },
            {
                key: 'callbacks',
                label: `Callbacks · ${props.counts.callbacks}`,
            },
            { key: 'missed', label: `Missed · ${props.counts.missed}` },
        ] as const,
);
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
                    v-for="f in filters"
                    :key="f.label"
                    :href="
                        teamUrl(
                            f.key
                                ? `/calling/calls?show=${f.key}`
                                : '/calling/calls',
                        )
                    "
                    class="rounded-full px-3 py-1.5 text-xs font-medium whitespace-nowrap transition-all sm:text-sm"
                    :class="
                        show === f.key
                            ? 'bg-primary text-primary-foreground shadow-md shadow-primary/30'
                            : 'text-muted-foreground hover:bg-accent hover:text-foreground'
                    "
                    >{{ f.label }}</Link
                >
            </nav>
        </div>
        <EmptyState
            v-if="!calls.data.length"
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
                    @click="goTo(calls.current_page - 1)"
                    >Previous</Button
                >
                <span class="text-muted-foreground"
                    >{{ calls.current_page }} / {{ calls.last_page }}</span
                >
                <Button
                    size="sm"
                    variant="outline"
                    :disabled="calls.current_page >= calls.last_page"
                    @click="goTo(calls.current_page + 1)"
                    >Next</Button
                >
            </div>
        </div>
    </div>
</template>
