<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import EmptyState from '@/components/calling/EmptyState.vue';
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
    s ? `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}` : '—';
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
        <EmptyState v-if="!calls.data.length" title="No finished calls yet" />
        <div v-else class="animate-rise overflow-x-auto surface">
            <table class="w-full text-sm">
                <thead
                    class="bg-muted/50 text-left text-xs tracking-wide text-muted-foreground uppercase"
                >
                    <tr>
                        <th class="px-5 py-3">When</th>
                        <th class="px-5 py-3">Contact</th>
                        <th class="px-5 py-3">Outcome</th>
                        <th class="px-5 py-3">Length</th>
                        <th class="px-5 py-3">Summary</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="c in calls.data"
                        :key="c.id"
                        class="border-t transition-colors hover:bg-accent/50"
                    >
                        <td class="px-5 py-3">
                            <Link
                                :href="teamUrl(`/calling/calls/${c.id}`)"
                                class="font-medium text-primary underline-offset-4 hover:underline"
                                >{{
                                    new Date(c.created_at).toLocaleString()
                                }}</Link
                            >
                        </td>
                        <td class="px-5 py-3">
                            {{ c.contact?.name ?? c.to_number
                            }}<span
                                v-if="c.is_test"
                                class="ml-1 text-xs text-muted-foreground"
                                >(test)</span
                            >
                        </td>
                        <td class="px-5 py-3">
                            <StatusBadge :status="c.outcome ?? c.status" />
                        </td>
                        <td class="px-5 py-3 tabular-nums">
                            {{ duration(c.duration_seconds) }}
                        </td>
                        <td
                            class="max-w-xs truncate px-5 py-3 text-muted-foreground"
                        >
                            {{ c.summary ?? '—' }}
                        </td>
                    </tr>
                </tbody>
            </table>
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
