<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import EmptyState from '@/components/calling/EmptyState.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
import { useTeamUrl } from '@/composables/useTeamUrl';
import type { CallRow, Paginated } from '@/types';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Call History', href: '#' }] },
});
defineProps<{ calls: Paginated<CallRow> }>();
const { teamUrl } = useTeamUrl();
const duration = (s: number | null) =>
    s ? `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}` : '—';
</script>

<template>
    <Head title="Call History" />
    <div class="flex flex-1 flex-col gap-6 p-4">
        <PageHeader
            title="Call History"
            description="Every finished call with its recording, transcript and summary."
        />
        <EmptyState v-if="!calls.data.length" title="No finished calls yet" />
        <div v-else class="overflow-hidden rounded-xl border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left text-muted-foreground">
                    <tr>
                        <th class="p-3">When</th>
                        <th class="p-3">Contact</th>
                        <th class="p-3">Outcome</th>
                        <th class="p-3">Length</th>
                        <th class="p-3">Summary</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="c in calls.data" :key="c.id" class="border-t">
                        <td class="p-3">
                            <Link
                                :href="teamUrl(`/calling/calls/${c.id}`)"
                                class="underline-offset-4 hover:underline"
                                >{{
                                    new Date(c.created_at).toLocaleString()
                                }}</Link
                            >
                        </td>
                        <td class="p-3">
                            {{ c.contact?.name ?? c.to_number
                            }}<span
                                v-if="c.is_test"
                                class="ml-1 text-xs text-muted-foreground"
                                >(test)</span
                            >
                        </td>
                        <td class="p-3">
                            <StatusBadge :status="c.outcome ?? c.status" />
                        </td>
                        <td class="p-3 tabular-nums">
                            {{ duration(c.duration_seconds) }}
                        </td>
                        <td class="max-w-xs truncate p-3 text-muted-foreground">
                            {{ c.summary ?? '—' }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
