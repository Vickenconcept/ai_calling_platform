<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import PageHeader from '@/components/calling/PageHeader.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
import type { CallRow } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Call History', href: '#' },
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
    <div class="flex flex-1 flex-col gap-6 p-4">
        <PageHeader
            :title="`Call to ${call.contact?.name ?? call.to_number}`"
            :description="`${call.agent?.name ?? 'Agent'} · ${new Date(call.created_at).toLocaleString()}`"
        >
            <StatusBadge :status="call.outcome ?? call.status" />
        </PageHeader>

        <div class="rounded-xl border bg-card p-5">
            <h2 class="font-medium">Summary</h2>
            <p class="mt-2 text-sm">{{ call.summary ?? 'No summary yet.' }}</p>
            <p
                v-if="call.interest_score !== null"
                class="mt-2 text-sm text-muted-foreground"
            >
                Interest score: {{ call.interest_score }}/100
            </p>
        </div>

        <div class="rounded-xl border bg-card p-5">
            <h2 class="font-medium">Recording</h2>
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

        <div class="rounded-xl border bg-card p-5">
            <h2 class="font-medium">Transcript</h2>
            <pre
                v-if="call.transcript"
                class="mt-2 font-sans text-sm whitespace-pre-wrap"
                >{{ call.transcript }}</pre>
            <p v-else class="mt-2 text-sm text-muted-foreground">
                No transcript yet.
            </p>
        </div>
    </div>
</template>
