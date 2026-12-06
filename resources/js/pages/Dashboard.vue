<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    Check,
    Circle,
    PhoneCall,
    PhoneIncoming,
    Star,
    UserX,
} from '@lucide/vue';
import { computed } from 'vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import StatCard from '@/components/calling/StatCard.vue';
import PendingInvitationsModal from '@/components/PendingInvitationsModal.vue';
import { useTeamUrl } from '@/composables/useTeamUrl';
import { dashboard } from '@/routes';
import type { DashboardInvitation, Team } from '@/types';

const props = defineProps<{
    pendingInvitations?: DashboardInvitation[];
    stats: {
        calls_7d: number;
        answered_7d: number;
        interested_7d: number;
        opt_outs_7d: number;
        live: number;
    };
    setup: {
        agents: number;
        numbers: number;
        contacts: number;
        campaigns_running: number;
        test_number_ready: boolean;
    };
    balanceCents: number;
}>();

defineOptions({
    layout: (props: { currentTeam?: Team | null }) => ({
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: props.currentTeam
                    ? dashboard(props.currentTeam.slug)
                    : '/',
            },
        ],
    }),
});

const { teamUrl } = useTeamUrl();

const steps = computed(() => [
    {
        done: props.setup.test_number_ready,
        label: 'Save your own number for test calls',
        href: teamUrl('/calling/integrations'),
    },
    {
        done: props.setup.numbers > 0,
        label: 'Add a phone number',
        href: teamUrl('/calling/numbers'),
    },
    {
        done: props.setup.agents > 0,
        label: 'Create and publish an AI agent',
        href: teamUrl('/calling/agents'),
    },
    {
        done: props.setup.contacts > 0,
        label: 'Upload your contacts (CSV)',
        href: teamUrl('/calling/contacts'),
    },
    {
        done: props.setup.campaigns_running > 0,
        label: 'Start a campaign',
        href: teamUrl('/calling/campaigns'),
    },
]);
</script>

<template>
    <Head title="Dashboard" />

    <PendingInvitationsModal
        v-if="pendingInvitations && pendingInvitations.length > 0"
        :invitations="pendingInvitations"
    />

    <div class="flex flex-1 flex-col gap-6 p-4">
        <PageHeader
            title="Dashboard"
            description="Your AI calling at a glance, last 7 days."
        />

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <StatCard
                :icon="PhoneCall"
                label="Calls"
                :value="stats.calls_7d"
                :hint="`${stats.live} live now`"
            />
            <StatCard
                :icon="PhoneIncoming"
                label="Answered"
                :value="stats.answered_7d"
            />
            <StatCard
                :icon="Star"
                label="Interested"
                :value="stats.interested_7d"
            />
            <StatCard
                :icon="UserX"
                label="Opt-outs"
                :value="stats.opt_outs_7d"
            />
        </div>

        <div class="rounded-xl border bg-card p-5">
            <h2 class="font-medium">Get set up</h2>
            <ul class="mt-3 space-y-2">
                <li v-for="s in steps" :key="s.label">
                    <Link
                        :href="s.href"
                        class="flex items-center gap-2 text-sm hover:underline"
                    >
                        <Check v-if="s.done" class="size-4 text-emerald-600" />
                        <Circle v-else class="size-4 text-muted-foreground" />
                        <span
                            :class="
                                s.done
                                    ? 'text-muted-foreground line-through'
                                    : ''
                            "
                            >{{ s.label }}</span
                        >
                    </Link>
                </li>
            </ul>
        </div>
    </div>
</template>
