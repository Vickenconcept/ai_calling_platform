<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Pencil,
    Phone,
    Plus,
    Rocket,
    ShieldCheck,
    Trash2,
} from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import AgentAvatar from '@/components/calling/AgentAvatar.vue';
import AgentForm from '@/components/calling/AgentForm.vue';
import EmptyState from '@/components/calling/EmptyState.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
import TestCallModal from '@/components/calling/TestCallModal.vue';
import { Button } from '@/components/ui/button';
import { useRegion } from '@/composables/useRegion';
import { useTeamUrl } from '@/composables/useTeamUrl';
import { useVoiceGroups } from '@/composables/useVoiceGroups';
import { persona } from '@/lib/agentPersonas';
import type { Agent, AgentTemplate, Industry, VoiceProfile } from '@/types';

defineOptions({ layout: { breadcrumbs: [{ title: 'AI Agents', href: '#' }] } });

const props = defineProps<{
    agents: Agent[];
    voiceProfiles: VoiceProfile[];
    countryLanguages: Record<string, string[]>;
    testNumber: string | null;
    numbers: { id: number; e164: string | null; label: string | null }[];
    contacts: { id: number; name: string | null }[];
    industries: Industry[];
    library: Record<string, Record<string, AgentTemplate>>;
    profile: {
        industry: string;
        goal: string | null;
        business_name: string;
        occupation: string | null;
    };
}>();
const { teamUrl } = useTeamUrl();
const open = ref(false);
const { country: homeCountry } = useRegion();
const country = ref(homeCountry.value ?? 'ALL');
// The voice local to the chosen country, so a new agent is almost ready.
const { suggested } = useVoiceGroups(
    () => props.voiceProfiles,
    () => props.countryLanguages,
    country,
);

// New agents start in the words of the workspace's own line of work.
const industry = ref(props.profile.industry);
const templates = computed(
    () => props.library[industry.value] ?? props.library.general,
);
const industryOptions = computed(() => [
    ...props.industries.map((i) => ({ value: i.key, label: i.label })),
    ...(props.profile.industry === 'other'
        ? [{ value: 'other', label: props.profile.occupation ?? 'My work' }]
        : []),
]);

const fresh = () => {
    const start =
        props.profile.goal && props.profile.goal in templates.value
            ? props.profile.goal
            : Object.keys(templates.value)[0];
    const t = templates.value[start];

    return {
        name: '',
        business_name: props.profile.business_name,
        use_case: start,
        objective: t.objective,
        voice_profile_id: suggested.value,
        opening_line: t.opening_line,
        transfer_number: '',
        facts: t.facts.join('\n'),
        questions: [...t.questions],
        restrictions: t.restrictions,
        personality: 'professional',
        speaking_speed: 'normal',
    };
};
const form = useForm(fresh());
const editing = ref<Agent | null>(null);
const startNew = () => {
    editing.value = null;
    industry.value = props.profile.industry;
    Object.assign(form, fresh());
    form.clearErrors();
    open.value = true;
};
const edit = (a: Agent) => {
    editing.value = a;
    Object.assign(form, {
        name: a.name,
        business_name: a.business_name,
        use_case: a.use_case in templates.value ? a.use_case : 'custom',
        objective: a.objective ?? '',
        voice_profile_id: a.voice_profile_id ?? '',
        opening_line: a.opening_line ?? '',
        transfer_number: a.transfer_number ?? '',
        facts: (a.knowledge ?? []).join('\n'),
        questions: [...(a.qualification_questions ?? [])],
        restrictions: a.restrictions ?? '',
        personality: a.personality,
        speaking_speed: a.speaking_speed,
    });
    form.clearErrors();
    open.value = true;
};
const profileLabel = (id: string | null) =>
    props.voiceProfiles.find((p) => p.id === id)?.label ?? 'Default voice';

const save = () => {
    form.transform(({ facts, questions, ...data }) => ({
        ...data,
        knowledge: facts
            .split('\n')
            .map((line) => line.trim())
            .filter(Boolean),
        qualification_questions: questions.map((q) => q.trim()).filter(Boolean),
    }));
    const options = {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    };

    if (editing.value) {
        form.put(teamUrl(`/calling/agents/${editing.value.id}`), options);
    } else {
        form.post(teamUrl('/calling/agents'), options);
    }
};
// The setup checklist links straight to the right window.
onMounted(() => {
    const query = new URLSearchParams(window.location.search);

    if (query.has('new')) {
        startNew();
    } else if (query.has('test')) {
        testing.value =
            props.agents.find((a) => a.status === 'published') ?? null;
    }
});
const publish = (a: Agent) =>
    router.post(
        teamUrl(`/calling/agents/${a.id}/publish`),
        {},
        { preserveScroll: true },
    );
const testing = ref<Agent | null>(null);
const remove = (a: Agent) =>
    confirm(`Delete ${a.name}?`) &&
    router.delete(teamUrl(`/calling/agents/${a.id}`), { preserveScroll: true });
</script>

<template>
    <Head title="AI Agents" />
    <div class="flex flex-1 flex-col gap-6 p-6">
        <PageHeader
            :title="
                open
                    ? editing
                        ? `Edit ${editing.name}`
                        : 'New agent'
                    : 'AI Agents'
            "
            :description="
                open
                    ? 'Pick a type, name it, go live. Everything else is optional.'
                    : 'Your callers: who they are and what they do.'
            "
        >
            <Button
                v-if="open"
                variant="outline"
                class="rounded-full"
                @click="open = false"
                ><ArrowLeft />Back to agents</Button
            >
            <Button
                v-else
                class="rounded-full shadow-lg shadow-primary/30"
                @click="startNew"
                ><Plus />New agent</Button
            >
        </PageHeader>

        <form v-if="open" class="space-y-6" @submit.prevent="save">
            <AgentForm
                v-model:form="form"
                v-model:country="country"
                v-model:industry="industry"
                :templates="templates"
                :industry-options="industryOptions"
                :voice-profiles="voiceProfiles"
                :country-languages="countryLanguages"
            />
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p
                    class="flex items-center gap-2 text-xs text-muted-foreground"
                >
                    <ShieldCheck class="size-4 text-emerald-600" />Says it is an
                    AI when asked, and stops calling people who ask.
                </p>
                <Button
                    type="submit"
                    size="lg"
                    class="rounded-full"
                    :disabled="form.processing"
                    ><Rocket />{{
                        form.processing
                            ? 'Saving…'
                            : editing
                              ? 'Save changes'
                              : 'Save and go live'
                    }}</Button
                >
            </div>
        </form>

        <template v-else>
            <EmptyState
                v-if="!agents.length"
                title="Create your first agent"
                description="Pick what it should do, name it and go live."
            >
                <Button class="rounded-full" @click="startNew"
                    ><Plus />New agent</Button
                >
            </EmptyState>
            <div v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                <article
                    v-for="(a, i) in agents"
                    :key="a.id"
                    class="relative flex surface-hover animate-rise flex-col overflow-hidden surface p-5"
                    :style="{ '--i': i }"
                >
                    <div
                        class="pointer-events-none absolute inset-x-0 top-0 h-24 bg-gradient-to-b to-transparent"
                        :class="persona(a.use_case).glow"
                    />
                    <div class="relative flex items-center gap-4">
                        <AgentAvatar :template="a.use_case" class="size-16" />
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-lg font-semibold">
                                {{ a.name }}
                            </div>
                            <div class="truncate text-sm text-muted-foreground">
                                {{ templates[a.use_case]?.label ?? 'Custom' }} ·
                                {{ a.business_name }}
                            </div>
                            <div class="truncate text-xs text-muted-foreground">
                                {{ profileLabel(a.voice_profile_id) }}
                            </div>
                        </div>
                    </div>
                    <div class="relative mt-4">
                        <StatusBadge :status="a.status" />
                    </div>
                    <div class="relative mt-4 flex gap-2">
                        <Button
                            v-if="a.status === 'published'"
                            size="sm"
                            class="flex-1 rounded-full"
                            @click="testing = a"
                            ><Phone />Test call</Button
                        >
                        <Button
                            v-else
                            size="sm"
                            class="flex-1 rounded-full"
                            @click="publish(a)"
                            ><Rocket />Go live</Button
                        >
                        <Button
                            size="sm"
                            variant="outline"
                            class="rounded-full"
                            @click="edit(a)"
                            ><Pencil />Edit</Button
                        >
                        <Button
                            size="icon-sm"
                            variant="ghost"
                            class="rounded-full"
                            aria-label="Delete"
                            @click="remove(a)"
                            ><Trash2
                        /></Button>
                    </div>
                </article>
            </div>
        </template>

        <TestCallModal
            :agent="testing"
            :saved-number="testNumber"
            :numbers="numbers"
            :contacts="contacts"
            @close="testing = null"
        />
    </div>
</template>
