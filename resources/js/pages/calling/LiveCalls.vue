<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { PhoneCall } from '@lucide/vue';
import { onBeforeUnmount, onMounted } from 'vue';
import EmptyState from '@/components/calling/EmptyState.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import SectionTabs from '@/components/calling/SectionTabs.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
import { useCallingNav } from '@/composables/useCallingNav';
import type { CallRow } from '@/types';

defineOptions({ layout: { breadcrumbs: [{ title: 'Calls', href: '#' }] } });
defineProps<{ calls: CallRow[] }>();
const { callTabs } = useCallingNav();

// Simple polling keeps the shell dependency-free; swap for websockets (Reverb) later.
let timer: ReturnType<typeof setInterval>;
onMounted(
    () => (timer = setInterval(() => router.reload({ only: ['calls'] }), 5000)),
);
onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
    <Head title="Live calls" />
    <div class="flex flex-1 flex-col gap-6 p-6">
        <PageHeader
            title="Calls"
            description="Queued, ringing and in progress. Updates every few seconds."
        />
        <div><SectionTabs :tabs="callTabs" /></div>
        <EmptyState
            v-if="!calls.length"
            title="No calls right now"
            description="Calls appear here as soon as a campaign or test call starts."
        />
        <div v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <div
                v-for="(c, i) in calls"
                :key="c.id"
                class="animate-rise surface p-5"
                :style="{ '--i': i }"
            >
                <div class="flex items-center justify-between">
                    <span
                        class="flex size-10 animate-live items-center justify-center rounded-full bg-emerald-500/15 text-emerald-600"
                        ><PhoneCall class="size-4"
                    /></span>
                    <StatusBadge :status="c.status" />
                </div>
                <div class="mt-3 font-semibold">
                    {{
                        c.contact?.name ??
                        (c.is_test ? 'Test call (you)' : c.to_number)
                    }}
                </div>
                <div class="text-sm text-muted-foreground tabular-nums">
                    {{ c.to_number }} · {{ c.campaign?.name ?? 'No campaign' }}
                </div>
            </div>
        </div>
    </div>
</template>
