<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted } from 'vue';
import EmptyState from '@/components/calling/EmptyState.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
import type { CallRow } from '@/types';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Live Calls', href: '#' }] },
});
defineProps<{ calls: CallRow[] }>();

// Simple polling keeps the shell dependency-free; swap for websockets (Reverb) later.
let timer: ReturnType<typeof setInterval>;
onMounted(
    () => (timer = setInterval(() => router.reload({ only: ['calls'] }), 5000)),
);
onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
    <Head title="Live Calls" />
    <div class="flex flex-1 flex-col gap-6 p-4">
        <PageHeader
            title="Live Calls"
            description="Calls that are queued, ringing or in progress. Updates every few seconds."
        />
        <EmptyState v-if="!calls.length" title="No calls right now" />
        <div v-else class="overflow-hidden rounded-xl border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left text-muted-foreground">
                    <tr>
                        <th class="p-3">Contact</th>
                        <th class="p-3">Number</th>
                        <th class="p-3">Campaign</th>
                        <th class="p-3">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="c in calls" :key="c.id" class="border-t">
                        <td class="p-3 font-medium">
                            {{
                                c.contact?.name ??
                                (c.is_test ? 'Test call (you)' : '—')
                            }}
                        </td>
                        <td class="p-3">{{ c.to_number }}</td>
                        <td class="p-3">{{ c.campaign?.name ?? '—' }}</td>
                        <td class="p-3"><StatusBadge :status="c.status" /></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
