<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Bot, Phone, Rocket } from '@lucide/vue';
import { computed } from 'vue';
import EmptyState from '@/components/calling/EmptyState.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import SelectField from '@/components/calling/SelectField.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTeamUrl } from '@/composables/useTeamUrl';
import type { Agent, VoiceProfile } from '@/types';

defineOptions({ layout: { breadcrumbs: [{ title: 'AI Agents', href: '#' }] } });

const props = defineProps<{ agents: Agent[]; voiceProfiles: VoiceProfile[] }>();
const { teamUrl } = useTeamUrl();

const form = useForm({
    name: '',
    business_name: '',
    use_case: 'lead_qualifier',
    objective: '',
    voice_profile_id: 'ng-english-female',
    opening_line: '',
    transfer_number: '',
});

const useCases = [
    { value: 'lead_qualifier', label: 'Qualify leads' },
    { value: 'appointment_setter', label: 'Book appointments' },
    { value: 'payment_reminder', label: 'Payment reminders' },
    { value: 'survey', label: 'Surveys and feedback' },
    { value: 'custom', label: 'Something else' },
];
const profileOptions = computed(() =>
    props.voiceProfiles.map((p) => ({
        value: p.id,
        label: `${p.label} (${p.region})`,
    })),
);
const profileLabel = (id: string | null) =>
    props.voiceProfiles.find((p) => p.id === id)?.label ?? 'Default voice';

const create = () =>
    form.post(teamUrl('/calling/agents'), {
        preserveScroll: true,
        onSuccess: () => form.reset('name', 'objective', 'opening_line'),
    });
const publish = (a: Agent) =>
    router.post(
        teamUrl(`/calling/agents/${a.id}/publish`),
        {},
        { preserveScroll: true },
    );
const testCall = (a: Agent) =>
    router.post(
        teamUrl(`/calling/agents/${a.id}/test-call`),
        {},
        { preserveScroll: true },
    );
const remove = (a: Agent) =>
    confirm(`Delete ${a.name}?`) &&
    router.delete(teamUrl(`/calling/agents/${a.id}`), { preserveScroll: true });
</script>

<template>
    <Head title="AI Agents" />
    <div class="flex flex-1 flex-col gap-6 p-4">
        <PageHeader
            title="AI Agents"
            description="Configure who calls, in which voice and language, and what they say."
        />

        <form
            class="grid gap-4 rounded-xl border bg-card p-5 md:grid-cols-2"
            @submit.prevent="create"
        >
            <div class="grid gap-2">
                <Label>Agent name</Label
                ><Input v-model="form.name" placeholder="Ada from Acme" />
                <p v-if="form.errors.name" class="text-sm text-destructive">
                    {{ form.errors.name }}
                </p>
            </div>
            <div class="grid gap-2">
                <Label>Business name</Label
                ><Input v-model="form.business_name" placeholder="Acme Ltd" />
                <p
                    v-if="form.errors.business_name"
                    class="text-sm text-destructive"
                >
                    {{ form.errors.business_name }}
                </p>
            </div>
            <div class="grid gap-2">
                <Label>What should it do?</Label
                ><SelectField v-model="form.use_case" :options="useCases" />
            </div>
            <div class="grid gap-2">
                <Label>Voice and language</Label
                ><SelectField
                    v-model="form.voice_profile_id"
                    :options="profileOptions"
                />
            </div>
            <div class="grid gap-2 md:col-span-2">
                <Label>Goal of the call</Label
                ><Input
                    v-model="form.objective"
                    placeholder="Find out if they want a demo and book a time"
                />
            </div>
            <div class="grid gap-2 md:col-span-2">
                <Label>Opening line</Label
                ><Input
                    v-model="form.opening_line"
                    placeholder="Hello, this is Ada from Acme. Is now a good time?"
                />
            </div>
            <div>
                <Button type="submit" :disabled="form.processing"
                    >Save agent</Button
                >
            </div>
        </form>

        <EmptyState
            v-if="!agents.length"
            title="No agents yet"
            description="Create your first agent above."
        />
        <div v-else class="grid gap-4 md:grid-cols-2">
            <div
                v-for="a in agents"
                :key="a.id"
                class="rounded-xl border bg-card p-5"
            >
                <div class="flex items-start justify-between gap-2">
                    <div class="flex items-center gap-2 font-medium">
                        <Bot class="size-4" />{{ a.name }}
                    </div>
                    <StatusBadge :status="a.status" />
                </div>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ a.business_name }} ·
                    {{ profileLabel(a.voice_profile_id) }}
                </p>
                <p v-if="a.objective" class="mt-2 text-sm">{{ a.objective }}</p>
                <div class="mt-4 flex flex-wrap gap-2">
                    <Button size="sm" @click="publish(a)"
                        ><Rocket />{{
                            a.status === 'published' ? 'Republish' : 'Publish'
                        }}</Button
                    >
                    <Button
                        v-if="a.status === 'published'"
                        size="sm"
                        variant="outline"
                        @click="testCall(a)"
                        ><Phone />Call my phone</Button
                    >
                    <Button size="sm" variant="ghost" @click="remove(a)"
                        >Delete</Button
                    >
                </div>
            </div>
        </div>
    </div>
</template>
