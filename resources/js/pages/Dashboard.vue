<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    Check,
    Circle,
    PhoneCall,
    PhoneIncoming,
    Star,
    UserX,
    Wallet,
} from '@lucide/vue';
import { computed } from 'vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import StatCard from '@/components/calling/StatCard.vue';
import PendingInvitationsModal from '@/components/PendingInvitationsModal.vue';
import { Button } from '@/components/ui/button';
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

const page = usePage();
const { teamUrl } = useTeamUrl();
const firstName = computed(
    () => String(page.props.auth.user?.name ?? '').split(' ')[0],
);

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
        label: 'Upload your contacts',
        href: teamUrl('/calling/contacts'),
    },
    {
        done: props.setup.campaigns_running > 0,
        label: 'Start a campaign',
        href: teamUrl('/calling/campaigns'),
    },
]);
const doneCount = computed(() => steps.value.filter((s) => s.done).length);
const nextStep = computed(() => steps.value.find((s) => !s.done));
</script>

<template>
    <Head title="Dashboard" />
    <PendingInvitationsModal
        v-if="pendingInvitations && pendingInvitations.length > 0"
        :invitations="pendingInvitations"
    />

    <div class="flex flex-1 flex-col gap-6 p-6">
        <PageHeader
            :title="`Welcome back, ${firstName}`"
            description="Your AI calling at a glance, last 7 days."
        >
            <Button variant="outline" as-child class="rounded-full"
                ><Link :href="teamUrl('/calling/live')"
                    ><span
                        v-if="stats.live"
                        class="size-2 animate-live rounded-full bg-emerald-500"
                    />{{ stats.live }} live now</Link
                ></Button
            >
            <Button as-child class="rounded-full shadow-lg shadow-primary/30"
                ><Link :href="teamUrl('/calling/campaigns')"
                    ><PhoneCall />New campaign</Link
                ></Button
            >
        </PageHeader>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard
                :index="0"
                :icon="PhoneCall"
                label="Calls"
                :value="stats.calls_7d"
                hint="Last 7 days"
            />
            <StatCard
                :index="1"
                tone="emerald"
                :icon="PhoneIncoming"
                label="Answered"
                :value="stats.answered_7d"
                hint="Real conversations"
            />
            <StatCard
                :index="2"
                tone="violet"
                :icon="Star"
                label="Interested"
                :value="stats.interested_7d"
                hint="Leads, callbacks, bookings"
            />
            <StatCard
                :index="3"
                tone="amber"
                :icon="UserX"
                label="Opt-outs"
                :value="stats.opt_outs_7d"
                hint="Added to do-not-call"
            />
        </div>

        <div class="grid gap-6 lg:grid-cols-3">
            <div
                class="relative animate-rise overflow-hidden surface p-6 lg:col-span-2"
                style="--i: 4"
            >
                <div class="mb-1 flex items-center justify-between">
                    <h2 class="text-lg font-semibold">Get set up</h2>
                    <span class="text-sm text-muted-foreground"
                        >{{ doneCount }} of {{ steps.length }} done</span
                    >
                </div>
                <div class="mb-5 h-2 overflow-hidden rounded-full bg-muted">
                    <div
                        class="h-full rounded-full bg-gradient-to-r from-sky-400 to-indigo-500 transition-all duration-700"
                        :style="{
                            width: `${(doneCount / steps.length) * 100}%`,
                        }"
                    />
                </div>
                <ul class="space-y-1">
                    <li v-for="s in steps" :key="s.label">
                        <Link
                            :href="s.href"
                            class="group flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm transition-colors hover:bg-accent"
                        >
                            <span
                                class="flex size-6 items-center justify-center rounded-full"
                                :class="
                                    s.done
                                        ? 'bg-emerald-500 text-white'
                                        : 'border text-muted-foreground'
                                "
                            >
                                <Check v-if="s.done" class="size-3.5" /><Circle
                                    v-else
                                    class="size-3"
                                />
                            </span>
                            <span
                                :class="
                                    s.done
                                        ? 'text-muted-foreground line-through'
                                        : 'font-medium'
                                "
                                >{{ s.label }}</span
                            >
                            <ArrowRight
                                class="ml-auto size-4 -translate-x-1 opacity-0 transition-all group-hover:translate-x-0 group-hover:opacity-60"
                            />
                        </Link>
                    </li>
                </ul>
                <Button v-if="nextStep" as-child class="mt-5 rounded-full"
                    ><Link :href="nextStep.href"
                        >Continue: {{ nextStep.label }}<ArrowRight /></Link
                ></Button>
            </div>

            <div
                class="relative animate-rise overflow-hidden surface p-6"
                style="--i: 5"
            >
                <div
                    class="pointer-events-none absolute -top-10 -right-10 size-40 animate-orb rounded-full bg-gradient-to-br from-sky-400/40 to-indigo-500/30 blur-2xl"
                />
                <div
                    class="relative flex items-center gap-2 text-sm text-muted-foreground"
                >
                    <Wallet class="size-4" />Balance
                </div>
                <div class="relative mt-2 text-4xl font-semibold tabular-nums">
                    {{ (balanceCents / 100).toFixed(2) }}
                </div>
                <p class="relative mt-1 text-sm text-muted-foreground">
                    Calls are billed per started minute.
                </p>
                <Button
                    variant="outline"
                    as-child
                    class="relative mt-5 rounded-full"
                    ><Link :href="teamUrl('/calling/billing')"
                        >Billing & usage</Link
                    ></Button
                >
            </div>
        </div>
    </div>
</template>
