<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ArrowRight,
    BriefcaseBusiness,
    Building2,
    CalendarDays,
    Car,
    Check,
    Church,
    Dumbbell,
    Gift,
    GraduationCap,
    HardHat,
    HeartPulse,
    Info,
    Landmark,
    LoaderCircle,
    Megaphone,
    Pill,
    Scale,
    Scissors,
    Shapes,
    ShieldCheck,
    Smile,
    Sun,
    Truck,
    Users,
    UtensilsCrossed,
    Wrench,
    House,
    ShoppingBag,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import type { Component } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import AgentAvatar from '@/components/calling/AgentAvatar.vue';
import CountrySelect from '@/components/calling/CountrySelect.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useRegion } from '@/composables/useRegion';
import { useTeamUrl } from '@/composables/useTeamUrl';
import { persona } from '@/lib/agentPersonas';
import { logout } from '@/routes';
import type { AgentTemplate, Industry } from '@/types';

const props = defineProps<{
    industries: Industry[];
    library: Record<string, Record<string, AgentTemplate>>;
    voices: { id: string; region: string }[];
    sharedNumber: string | null;
    trial: { days_left: number; minutes_limit: number } | null;
    designed?: {
        goals: string[];
        templates: Record<string, AgentTemplate>;
    } | null;
}>();
const { teamUrl } = useTeamUrl();
const { country } = useRegion();

const icons: Record<string, Component> = {
    healthcare: HeartPulse,
    dental: Smile,
    pharmacy: Pill,
    school: GraduationCap,
    real_estate: House,
    engineering: HardHat,
    home_services: Wrench,
    solar: Sun,
    automotive: Car,
    hospitality: UtensilsCrossed,
    beauty: Scissors,
    fitness: Dumbbell,
    legal: Scale,
    finance: Landmark,
    insurance: ShieldCheck,
    retail: ShoppingBag,
    logistics: Truck,
    events: CalendarDays,
    recruitment: Users,
    religious: Church,
    agency: Megaphone,
    general: Shapes,
};

const form = useForm({
    industry: '',
    occupation: '',
    business_name: '',
    role: '',
    country: country.value ?? '',
    goal: '',
    agent_name: 'Ada',
    voice_profile_id: '',
    test_number: '',
    confirm_test_number: false,
});

const steps = [
    {
        title: 'What kind of work do you do?',
        hint: 'Your agent will learn the words and manners of that work.',
        fields: ['industry', 'occupation'],
    },
    {
        title: 'Tell us about you',
        hint: 'This is who your agent says it is calling for.',
        fields: ['business_name', 'role', 'country'],
    },
    {
        title: 'What should your first agent do?',
        hint: 'You can add more agents for other jobs later.',
        fields: ['goal', 'agent_name'],
    },
    {
        title: 'Where can it call you?',
        hint: 'So you can hear your agent before it speaks to anyone else.',
        fields: ['test_number', 'confirm_test_number'],
    },
];
const step = ref(0);
const progress = computed(() => ((step.value + 1) / steps.length) * 100);

// Jobs made for a typed-in line of work, once they have arrived.
const own = computed(() =>
    form.industry === 'other' ? (props.designed ?? null) : null,
);
const designing = ref(false);
const templates = computed(
    () =>
        own.value?.templates ??
        props.library[form.industry] ??
        props.library.general,
);
// Only the jobs that fit this line of work are offered.
const goals = computed(() => {
    if (own.value) {
        return own.value.goals;
    }

    const field = props.industries.find(
        (i) =>
            i.key === (form.industry === 'other' ? 'general' : form.industry),
    );

    return field?.goals ?? [];
});
const design = () => {
    designing.value = true;
    router.reload({
        only: ['designed'],
        data: { occupation: form.occupation },
        // Coming back to this step keeps the job already picked.
        onSuccess: () => {
            if (!goals.value.includes(form.goal)) {
                form.goal = goals.value[0];
            }
        },
        onFinish: () => (designing.value = false),
    });
};
const opening = computed(() =>
    (templates.value[form.goal]?.opening_line ?? '')
        .replaceAll('{{agent_name}}', form.agent_name.trim() || 'your agent')
        .replaceAll(
            '{{business_name}}',
            form.business_name.trim() || 'your business',
        ),
);

const chooseIndustry = (key: string) => {
    form.industry = key;
    form.goal = '';
};

const ready = computed(() => {
    switch (step.value) {
        case 0:
            return (
                form.industry !== '' &&
                (form.industry !== 'other' || form.occupation.trim() !== '')
            );
        case 1:
            return form.business_name.trim() !== '' && form.country !== '';
        case 2:
            return form.goal !== '' && form.agent_name.trim() !== '';
        default:
            return !form.test_number.trim() || form.confirm_test_number;
    }
});

const next = () => {
    if (!ready.value) {
        return;
    }

    if (step.value === 1) {
        if (form.industry === 'other') {
            design();
        } else if (!form.goal) {
            form.goal = goals.value[0];
        }
    }

    if (step.value < steps.length - 1) {
        step.value++;

        return;
    }

    form.voice_profile_id =
        props.voices.find((v) => v.region === form.country)?.id ??
        'int-english-female';
    form.post(teamUrl('/onboarding'), {
        onError: (errors) => {
            const at = steps.findIndex((s) =>
                s.fields.some((field) => field in errors),
            );
            step.value = at === -1 ? step.value : at;
        },
    });
};

const card = (active: boolean) => [
    'rounded-2xl border-2 bg-card text-left transition hover:shadow-md',
    active
        ? 'border-primary bg-primary/5 shadow-sm'
        : 'border-border hover:border-primary/40',
];
</script>

<template>
    <div
        class="flex min-h-svh flex-col bg-gradient-to-b from-sky-50 via-background to-background dark:from-sky-950/30"
    >
        <Head title="Set up your account" />

        <header class="flex items-center justify-between px-5 py-4 sm:px-8">
            <AppLogoIcon class="size-8" />
            <Link
                :href="logout()"
                as="button"
                class="text-sm text-muted-foreground hover:text-foreground"
                >Log out</Link
            >
        </header>

        <form
            class="mx-auto flex w-full max-w-3xl flex-1 flex-col px-4 pb-10"
            @submit.prevent="next"
        >
            <div class="mb-6 space-y-2">
                <p class="text-xs font-medium text-muted-foreground">
                    Step {{ step + 1 }} of {{ steps.length }}
                </p>
                <div class="h-1.5 overflow-hidden rounded-full bg-muted">
                    <div
                        class="h-full rounded-full bg-primary transition-all duration-500"
                        :style="{ width: `${progress}%` }"
                    />
                </div>
            </div>

            <section :key="step" class="animate-rise surface p-5 sm:p-8">
                <h1 class="text-2xl font-semibold tracking-tight">
                    {{ steps[step].title }}
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ steps[step].hint }}
                </p>

                <div v-if="step === 0" class="mt-6 space-y-4">
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                        <button
                            v-for="i in industries"
                            :key="i.key"
                            type="button"
                            :aria-pressed="form.industry === i.key"
                            :class="card(form.industry === i.key)"
                            class="flex flex-col items-start gap-2 p-3 sm:flex-row sm:items-center"
                            @click="chooseIndustry(i.key)"
                        >
                            <span
                                class="grid size-9 shrink-0 place-items-center rounded-xl bg-primary/10 text-primary"
                            >
                                <component
                                    :is="icons[i.key] ?? BriefcaseBusiness"
                                    class="size-4.5"
                                />
                            </span>
                            <span class="text-sm leading-snug font-medium">{{
                                i.label
                            }}</span>
                        </button>
                        <button
                            type="button"
                            :aria-pressed="form.industry === 'other'"
                            :class="card(form.industry === 'other')"
                            class="flex flex-col items-start gap-2 p-3 sm:flex-row sm:items-center"
                            @click="chooseIndustry('other')"
                        >
                            <span
                                class="grid size-9 shrink-0 place-items-center rounded-xl bg-muted"
                                ><Building2 class="size-4.5"
                            /></span>
                            <span class="text-sm leading-snug font-medium"
                                >Something else</span
                            >
                        </button>
                    </div>
                    <div v-if="form.industry === 'other'" class="grid gap-2">
                        <Label for="occupation">What do you do?</Label>
                        <Input
                            id="occupation"
                            v-model="form.occupation"
                            v-focus
                            maxlength="120"
                            placeholder="e.g. Fish farming"
                        />
                    </div>
                    <InputError
                        :message="
                            form.errors.industry ?? form.errors.occupation
                        "
                    />
                </div>

                <div v-else-if="step === 1" class="mt-6 grid gap-5">
                    <div class="grid gap-2">
                        <Label for="business">Business or your name</Label>
                        <Input
                            id="business"
                            v-model="form.business_name"
                            v-focus
                            maxlength="191"
                            placeholder="e.g. St. Mary Clinic"
                        />
                        <InputError :message="form.errors.business_name" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="role"
                            >Your role
                            <span class="font-normal text-muted-foreground"
                                >(optional)</span
                            ></Label
                        >
                        <Input
                            id="role"
                            v-model="form.role"
                            maxlength="120"
                            placeholder="e.g. Owner, front desk, doctor"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label>Where are the people you call?</Label>
                        <CountrySelect v-model="form.country" />
                        <InputError :message="form.errors.country" />
                    </div>
                </div>

                <div
                    v-else-if="step === 2 && designing"
                    class="mt-6 space-y-3"
                    role="status"
                >
                    <p
                        class="flex items-center gap-2 text-sm text-muted-foreground"
                    >
                        <LoaderCircle class="size-4 animate-spin" /> Designing
                        agents for {{ form.occupation }}…
                    </p>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div
                            v-for="n in 4"
                            :key="n"
                            class="h-20 animate-pulse rounded-2xl bg-muted"
                        />
                    </div>
                </div>

                <div v-else-if="step === 2" class="mt-6 space-y-5">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <button
                            v-for="key in goals"
                            :key="key"
                            type="button"
                            :aria-pressed="form.goal === key"
                            :class="card(form.goal === key)"
                            class="flex items-center gap-3 p-3"
                            @click="form.goal = key"
                        >
                            <AgentAvatar
                                :template="key"
                                :country="form.country"
                                class="size-12"
                            />
                            <span class="min-w-0 flex-1">
                                <span class="block font-semibold">{{
                                    templates[key].label
                                }}</span>
                                <span
                                    class="block text-sm text-muted-foreground"
                                    >{{
                                        templates[key].tagline ||
                                        persona(key).tagline
                                    }}</span
                                >
                            </span>
                            <Check
                                v-if="form.goal === key"
                                class="size-5 shrink-0 text-primary"
                            />
                        </button>
                    </div>
                    <div class="grid gap-2">
                        <Label for="agent-name">Your agent's name</Label>
                        <Input
                            id="agent-name"
                            v-model="form.agent_name"
                            placeholder="e.g. Ada"
                            maxlength="191"
                        />
                        <InputError :message="form.errors.agent_name" />
                    </div>
                    <div v-if="opening" class="rounded-2xl bg-muted/60 p-4">
                        <p class="text-xs font-medium text-muted-foreground">
                            It will open with
                        </p>
                        <p class="mt-1">“{{ opening }}”</p>
                    </div>
                </div>

                <div v-else class="mt-6 space-y-5">
                    <div class="grid gap-2">
                        <Label for="phone"
                            >Your own phone number
                            <span class="font-normal text-muted-foreground"
                                >(optional, you can add it later)</span
                            ></Label
                        >
                        <Input
                            id="phone"
                            v-model="form.test_number"
                            v-focus
                            type="tel"
                            placeholder="e.g. +234 803 000 0000"
                        />
                        <InputError :message="form.errors.test_number" />
                    </div>
                    <label
                        v-if="form.test_number.trim()"
                        class="flex items-start gap-2 text-sm"
                    >
                        <input
                            v-model="form.confirm_test_number"
                            type="checkbox"
                            class="mt-0.5 size-4 accent-primary"
                        />
                        This is my own phone and I agree to receive test calls
                        on it.
                    </label>

                    <div
                        v-if="trial"
                        class="flex gap-3 rounded-2xl bg-emerald-500/10 p-4"
                    >
                        <Gift
                            class="size-5 shrink-0 text-emerald-600 dark:text-emerald-300"
                        />
                        <p class="text-sm">
                            Your free trial runs for
                            <strong>{{ trial.days_left }} days</strong
                            ><template v-if="trial.minutes_limit">
                                with
                                <strong
                                    >{{ trial.minutes_limit }} call
                                    minutes</strong
                                ></template
                            >.
                        </p>
                    </div>
                    <div
                        v-if="sharedNumber"
                        class="flex gap-3 rounded-2xl bg-sky-500/10 p-4"
                    >
                        <Info
                            class="size-5 shrink-0 text-sky-600 dark:text-sky-300"
                        />
                        <p class="text-sm">
                            Calls go out from a shared number,
                            <strong class="tabular-nums">{{
                                sharedNumber
                            }}</strong>. Others use it too, so it can be busy at
                            times. You can request your own number later.
                        </p>
                    </div>
                </div>
            </section>

            <div class="mt-5 flex items-center justify-between gap-3">
                <Button
                    v-if="step > 0"
                    type="button"
                    variant="ghost"
                    :disabled="form.processing"
                    @click="step--"
                    ><ArrowLeft class="size-4" />Back</Button
                >
                <Button
                    type="submit"
                    class="ml-auto rounded-full px-6"
                    :disabled="!ready || form.processing || designing"
                >
                    <template v-if="form.processing"
                        ><LoaderCircle class="size-4 animate-spin" />Creating
                        your agent…</template
                    >
                    <template v-else-if="step === steps.length - 1"
                        >Create my agent<Check class="size-4"
                    /></template>
                    <template v-else
                        >Continue<ArrowRight class="size-4"
                    /></template>
                </Button>
            </div>
        </form>
    </div>
</template>
