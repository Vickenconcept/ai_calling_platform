<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ChevronRight, PhoneCall } from '@lucide/vue';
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
defineProps<{ calls: Paginated<CallRow> }>();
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
const goTo = (page: number) => router.get(teamUrl('/calling/calls'), { page });
</script>

<template>
    <Head title="Call history" />
    <div class="flex flex-1 flex-col gap-6 p-6">
        <PageHeader
            title="Calls"
            description="Every finished call with its recording, transcript and summary."
        />
        <div><SectionTabs :tabs="callTabs" /></div>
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
                                :status="c.outcome ?? c.status"
                            />
                        </span>
                        <StatusBadge
                            class="!hidden sm:!inline-flex"
                            :status="c.outcome ?? c.status"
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
