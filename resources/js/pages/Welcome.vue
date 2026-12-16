<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    Check,
    MessageCircle,
    PhoneIncoming,
    PhoneOutgoing,
    Sparkles,
    TrendingUp,
} from '@lucide/vue';
import AgentAvatar from '@/components/calling/AgentAvatar.vue';
import SiteFooter from '@/components/SiteFooter.vue';
import SiteHeader from '@/components/SiteHeader.vue';
import { Button } from '@/components/ui/button';
import { register } from '@/routes';

defineProps<{
    trial: { days: number; minutes: number };
    pricePerMinuteCents: number;
    payWith: string[];
    industries: string[];
}>();

// Visitors in Black African time zones see Black agents, as their workspace will.
const zone = Intl.DateTimeFormat().resolvedOptions().timeZone;
const visitor =
    zone.startsWith('Africa/') &&
    !/Cairo|Casablanca|Algiers|Tunis|Tripoli/.test(zone)
        ? 'NG'
        : null;

const faces = ['receptionist', 'lead_qualifier', 'reminder', 'survey'];
const steps = [
    {
        title: 'Say what you do',
        text: 'Pick your line of work. Your first agent is written for it, in its words and manners.',
    },
    {
        title: 'Hear it on your phone',
        text: 'Test call your own number, then change anything it says.',
    },
    {
        title: 'Let it work',
        text: 'Call your list, or answer callers on your own number. Every call is written down.',
    },
];
const features = [
    {
        icon: PhoneOutgoing,
        title: 'Calls your list',
        text: 'Reminders, follow-ups, bookings and surveys, inside the hours you set. People who say stop are not called again.',
    },
    {
        icon: PhoneIncoming,
        title: 'Answers your callers',
        text: 'A receptionist on your own number that takes names, questions and messages.',
    },
    {
        icon: TrendingUp,
        title: 'Shows what keeps coming up',
        text: 'Complaints, compliments and unanswered questions, this week against last.',
    },
    {
        icon: MessageCircle,
        title: 'Ask your calls',
        text: 'Ask in plain words and get an answer with links to the calls behind it.',
    },
];
</script>

<template>
    <Head title="AI calls for your business">
        <meta
            name="description"
            content="AI agents that call and answer for your business, then show you what people are saying."
        />
    </Head>
    <div
        class="flex min-h-svh flex-col bg-gradient-to-b from-sky-50 via-background to-background dark:from-sky-950/30"
    >
        <SiteHeader />

        <main class="flex-1">
            <section
                class="mx-auto grid w-full max-w-6xl items-center gap-10 px-5 py-12 lg:grid-cols-2 lg:py-20"
            >
                <div class="animate-rise">
                    <h1
                        class="text-4xl font-bold tracking-tight text-balance sm:text-5xl"
                    >
                        AI agents that make your calls,
                        <span
                            class="bg-gradient-to-r from-sky-500 to-indigo-600 bg-clip-text text-transparent"
                            >and tell you what people say</span
                        >
                    </h1>
                    <p class="mt-5 max-w-xl text-lg text-muted-foreground">
                        For clinics, schools, shops, salons and any business
                        that lives on the phone. Set up in a few minutes.
                    </p>
                    <div class="mt-7 flex flex-wrap items-center gap-3">
                        <Button as-child size="lg" class="rounded-full px-7">
                            <Link :href="register()"
                                >Start free <ArrowRight class="size-4"
                            /></Link>
                        </Button>
                        <p
                            v-if="trial.days"
                            class="text-sm text-muted-foreground"
                        >
                            {{ trial.days }} days free<template
                                v-if="trial.minutes"
                                >, {{ trial.minutes }} call minutes</template
                            >
                        </p>
                    </div>
                </div>

                <div class="animate-rise surface p-6" style="--i: 2">
                    <div class="flex items-center justify-between">
                        <div class="flex -space-x-3">
                            <AgentAvatar
                                v-for="face in faces"
                                :key="face"
                                :template="face"
                                :country="visitor"
                                class="size-14"
                            />
                        </div>
                        <span
                            class="rounded-full bg-muted px-3 py-1 text-xs text-muted-foreground"
                            >Example</span
                        >
                    </div>
                    <h2 class="mt-6 flex items-center gap-2 font-semibold">
                        <Sparkles class="size-4 text-primary" /> What your calls
                        said this week
                    </h2>
                    <ul class="mt-3 space-y-2 text-sm">
                        <li class="rounded-2xl bg-rose-500/10 p-3">
                            <strong>Waiting time</strong> came up 6 times, 1 the
                            week before.
                        </li>
                        <li class="rounded-2xl bg-amber-500/10 p-3">
                            3 callers asked about
                            <strong>insurance</strong> and got no answer.
                        </li>
                        <li class="rounded-2xl bg-emerald-500/10 p-3">
                            4 people praised your
                            <strong>nursing team</strong>.
                        </li>
                    </ul>
                </div>
            </section>

            <section class="mx-auto w-full max-w-6xl px-5 py-10">
                <h2 class="text-2xl font-semibold tracking-tight">
                    How it works
                </h2>
                <ol class="mt-5 grid gap-4 md:grid-cols-3">
                    <li
                        v-for="(s, n) in steps"
                        :key="s.title"
                        class="surface p-5"
                    >
                        <span
                            class="grid size-9 place-items-center rounded-full bg-primary font-semibold text-primary-foreground"
                            >{{ n + 1 }}</span
                        >
                        <h3 class="mt-3 font-semibold">{{ s.title }}</h3>
                        <p class="mt-1 text-sm text-muted-foreground">
                            {{ s.text }}
                        </p>
                    </li>
                </ol>
            </section>

            <section class="mx-auto w-full max-w-6xl px-5 py-10">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div
                        v-for="f in features"
                        :key="f.title"
                        class="flex gap-4 surface p-5"
                    >
                        <span
                            class="grid size-11 shrink-0 place-items-center rounded-2xl bg-primary/10 text-primary"
                            ><component :is="f.icon" class="size-5"
                        /></span>
                        <div>
                            <h3 class="font-semibold">{{ f.title }}</h3>
                            <p class="mt-1 text-sm text-muted-foreground">
                                {{ f.text }}
                            </p>
                        </div>
                    </div>
                </div>
            </section>

            <section class="mx-auto w-full max-w-6xl px-5 py-10">
                <h2 class="text-2xl font-semibold tracking-tight">
                    Made for your line of work
                </h2>
                <ul class="mt-5 flex flex-wrap gap-2">
                    <li
                        v-for="i in industries"
                        :key="i"
                        class="rounded-full border bg-card px-4 py-2 text-sm"
                    >
                        {{ i }}
                    </li>
                    <li class="rounded-full border bg-card px-4 py-2 text-sm">
                        …or tell us yours
                    </li>
                </ul>
            </section>

            <section class="mx-auto w-full max-w-3xl px-5 py-12 text-center">
                <h2 class="text-2xl font-semibold tracking-tight">
                    Pay only for the minutes you use
                </h2>
                <p class="mt-3 text-4xl font-bold">
                    ${{ (pricePerMinuteCents / 100).toFixed(2) }}
                    <span class="text-base font-normal text-muted-foreground"
                        >per call minute</span
                    >
                </p>
                <ul
                    class="mt-4 flex flex-wrap justify-center gap-x-6 gap-y-2 text-sm text-muted-foreground"
                >
                    <li class="flex items-center gap-1.5">
                        <Check class="size-4 text-emerald-500" /> No monthly
                        plan
                    </li>
                    <li v-if="payWith.length" class="flex items-center gap-1.5">
                        <Check class="size-4 text-emerald-500" /> Pay with
                        {{ payWith.join(' or ') }}
                    </li>
                    <li class="flex items-center gap-1.5">
                        <Check class="size-4 text-emerald-500" /> Your own
                        number costs extra each month
                    </li>
                </ul>
                <Button as-child size="lg" class="mt-6 rounded-full px-7">
                    <Link :href="register()">Create your account</Link>
                </Button>
            </section>
        </main>

        <SiteFooter />
    </div>
</template>
