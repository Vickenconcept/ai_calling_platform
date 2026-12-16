<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import PageHeader from '@/components/calling/PageHeader.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
import type { CallRow } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Calls', href: '#' },
            { title: 'Call', href: '#' },
        ],
    },
});
defineProps<{
    call: CallRow & {
        transcript: string | null;
        recording_url: string | null;
        interest_score: number | null;
        disconnection_reason: string | null;
    };
}>();
</script>

<template>
    <Head title="Call" />
    <div class="flex flex-1 flex-col gap-6 p-6">
        <PageHeader
            :title="`Call ${call.direction === 'inbound' ? 'from' : 'to'} ${call.contact?.name ?? call.to_number}`"
            :description="`${call.agent?.name ?? 'Agent'} · ${new Date(call.created_at).toLocaleString()}`"
        >
            <StatusBadge :status="call.outcome ?? call.status" />
        </PageHeader>
        <div class="grid gap-6 lg:grid-cols-3">
            <div class="space-y-6">
                <div class="animate-rise surface p-5" style="--i: 1">
                    <h2 class="font-semibold">Summary</h2>
                    <p class="mt-2 text-sm">
                        {{ call.summary ?? 'No summary yet.' }}
                    </p>
                    <div v-if="call.interest_score !== null" class="mt-4">
                        <div
                            class="flex justify-between text-xs text-muted-foreground"
                        >
                            <span>Interest</span
                            ><span>{{ call.interest_score }}/100</span>
                        </div>
                        <div
                            class="mt-1 h-2 overflow-hidden rounded-full bg-muted"
                        >
                            <div
                                class="h-full rounded-full bg-gradient-to-r from-sky-400 to-indigo-500"
                                :style="{ width: `${call.interest_score}%` }"
                            />
                        </div>
                    </div>
                </div>
                <div class="animate-rise surface p-5" style="--i: 2">
                    <h2 class="font-semibold">Recording</h2>
                    <audio
                        v-if="call.recording_url"
                        :src="call.recording_url"
                        controls
                        class="mt-2 w-full"
                    />
                    <p v-else class="mt-2 text-sm text-muted-foreground">
                        No recording. Recording is off unless you turn it on in
                        Integrations.
                    </p>
                </div>
            </div>
            <div class="animate-rise surface p-5 lg:col-span-2" style="--i: 3">
                <h2 class="font-semibold">Transcript</h2>
                <pre
                    v-if="call.transcript"
                    class="mt-3 font-sans text-sm leading-relaxed whitespace-pre-wrap"
                    >{{ call.transcript }}</pre>
                <p v-else class="mt-2 text-sm text-muted-foreground">
                    No transcript yet.
                </p>
            </div>
        </div>
    </div>
</template>
