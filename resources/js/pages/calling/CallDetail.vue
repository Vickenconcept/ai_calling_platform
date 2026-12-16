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
        analysed_at: string | null;
        mood: string | null;
        urgent: boolean;
        insights: {
            id: number;
            kind: 'complaint' | 'praise' | 'request' | 'unanswered';
            topic: string;
            detail: string;
            quote: string;
            severity: string;
        }[];
    };
}>();

const kinds = {
    complaint: {
        label: 'Complaint',
        tone: 'bg-rose-500/15 text-rose-700 dark:text-rose-300',
    },
    praise: {
        label: 'Praise',
        tone: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300',
    },
    request: {
        label: 'Request',
        tone: 'bg-sky-500/15 text-sky-700 dark:text-sky-300',
    },
    unanswered: {
        label: 'Unanswered question',
        tone: 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
    },
};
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
            <div class="space-y-6 lg:col-span-2">
                <div
                    v-if="call.analysed_at"
                    class="animate-rise surface p-5"
                    style="--i: 3"
                >
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="mr-auto font-semibold">What came up</h2>
                        <span
                            v-if="call.urgent"
                            class="rounded-full bg-rose-600 px-2.5 py-0.5 text-xs font-medium text-white"
                            >Needs action today</span
                        >
                        <span
                            class="rounded-full bg-muted px-2.5 py-0.5 text-xs font-medium capitalize"
                            >{{ call.mood }}</span
                        >
                    </div>
                    <p
                        v-if="!call.insights.length"
                        class="mt-2 text-sm text-muted-foreground"
                    >
                        Nothing to report from this call.
                    </p>
                    <ul v-else class="mt-3 space-y-4">
                        <li v-for="i in call.insights" :key="i.id">
                            <div class="flex flex-wrap items-center gap-2">
                                <span
                                    class="rounded-full px-2.5 py-0.5 text-xs font-medium"
                                    :class="kinds[i.kind].tone"
                                    >{{ kinds[i.kind].label }}</span
                                >
                                <span class="text-sm font-medium capitalize">{{
                                    i.topic
                                }}</span>
                            </div>
                            <p class="mt-1 text-sm">{{ i.detail }}</p>
                            <p class="mt-1 text-sm text-muted-foreground">
                                “{{ i.quote }}”
                            </p>
                        </li>
                    </ul>
                </div>
                <div class="animate-rise surface p-5" style="--i: 4">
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
    </div>
</template>
