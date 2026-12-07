<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Bot, Phone, Plus, Rocket, Trash2 } from '@lucide/vue';
import { ref, watch } from 'vue';
import AppModal from '@/components/calling/AppModal.vue';
import CountrySelect from '@/components/calling/CountrySelect.vue';
import EmptyState from '@/components/calling/EmptyState.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import SearchSelect from '@/components/calling/SearchSelect.vue';
import SelectField from '@/components/calling/SelectField.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useRegion } from '@/composables/useRegion';
import { useTeamUrl } from '@/composables/useTeamUrl';
import { useVoiceGroups } from '@/composables/useVoiceGroups';
import type { Agent, VoiceProfile } from '@/types';

defineOptions({ layout: { breadcrumbs: [{ title: 'AI Agents', href: '#' }] } });

const props = defineProps<{
    agents: Agent[];
    voiceProfiles: VoiceProfile[];
    countryLanguages: Record<string, string[]>;
}>();
const { teamUrl } = useTeamUrl();
const open = ref(false);
const { country: homeCountry } = useRegion();
const country = ref(homeCountry.value ?? 'ALL');
const { groups: voiceGroups, suggested } = useVoiceGroups(
    () => props.voiceProfiles,
    () => props.countryLanguages,
    country,
);

const form = useForm({
    name: '',
    business_name: '',
    use_case: 'lead_qualifier',
    objective: '',
    voice_profile_id: suggested.value,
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
// Browsing another country preselects its voice; the user can still pick any.
watch(country, () => {
    if (country.value !== 'ALL') {
        form.voice_profile_id = suggested.value;
    }
});
const profileLabel = (id: string | null) =>
    props.voiceProfiles.find((p) => p.id === id)?.label ?? 'Default voice';

const create = () =>
    form.post(teamUrl('/calling/agents'), {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            form.reset('name', 'objective', 'opening_line');
        },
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
    <div class="flex flex-1 flex-col gap-6 p-6">
        <PageHeader
            title="AI Agents"
            description="Who calls, in which voice and language, and what they say."
        >
            <Button
                class="rounded-full shadow-lg shadow-primary/30"
                @click="open = true"
                ><Plus />New agent</Button
            >
        </PageHeader>

        <EmptyState
            v-if="!agents.length"
            title="Create your first agent"
            description="Pick a voice, say what the call is for, and publish."
        >
            <Button class="rounded-full" @click="open = true"
                ><Plus />New agent</Button
            >
        </EmptyState>
        <div v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <div
                v-for="(a, i) in agents"
                :key="a.id"
                class="surface-hover animate-rise surface p-5"
                :style="{ '--i': i }"
            >
                <div class="flex items-start justify-between gap-2">
                    <div class="flex items-center gap-3">
                        <span
                            class="flex size-11 items-center justify-center rounded-2xl bg-gradient-to-br from-sky-400 to-indigo-600 text-white shadow-md shadow-indigo-500/30"
                            ><Bot class="size-5"
                        /></span>
                        <div>
                            <div class="font-semibold">{{ a.name }}</div>
                            <div class="text-xs text-muted-foreground">
                                {{ a.business_name }}
                            </div>
                        </div>
                    </div>
                    <StatusBadge :status="a.status" />
                </div>
                <p class="mt-3 text-sm text-muted-foreground">
                    {{ profileLabel(a.voice_profile_id) }}
                </p>
                <p v-if="a.objective" class="mt-2 line-clamp-2 text-sm">
                    {{ a.objective }}
                </p>
                <div class="mt-4 flex flex-wrap gap-2">
                    <Button size="sm" class="rounded-full" @click="publish(a)"
                        ><Rocket />{{
                            a.status === 'published' ? 'Republish' : 'Publish'
                        }}</Button
                    >
                    <Button
                        v-if="a.status === 'published'"
                        size="sm"
                        variant="outline"
                        class="rounded-full"
                        @click="testCall(a)"
                        ><Phone />Call my phone</Button
                    >
                    <Button
                        size="icon-sm"
                        variant="ghost"
                        class="ml-auto rounded-full"
                        aria-label="Delete"
                        @click="remove(a)"
                        ><Trash2
                    /></Button>
                </div>
            </div>
        </div>

        <AppModal
            v-model:open="open"
            title="New AI agent"
            description="You can change everything later and republish."
        >
            <form id="agent-form" class="grid gap-4" @submit.prevent="create">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label>Agent name</Label
                        ><Input
                            v-model="form.name"
                            placeholder="Ada from Acme"
                        />
                        <p
                            v-if="form.errors.name"
                            class="text-sm text-destructive"
                        >
                            {{ form.errors.name }}
                        </p>
                    </div>
                    <div class="grid gap-2">
                        <Label>Business name</Label
                        ><Input
                            v-model="form.business_name"
                            placeholder="Acme Ltd"
                        />
                        <p
                            v-if="form.errors.business_name"
                            class="text-sm text-destructive"
                        >
                            {{ form.errors.business_name }}
                        </p>
                    </div>
                    <div class="grid gap-2">
                        <Label>What should it do?</Label
                        ><SelectField
                            v-model="form.use_case"
                            :options="useCases"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label>Country you are calling</Label
                        ><CountrySelect v-model="country" allow-all />
                    </div>
                    <div class="grid gap-2 sm:col-span-2">
                        <Label>Voice and language</Label
                        ><SearchSelect
                            v-model="form.voice_profile_id"
                            :groups="voiceGroups"
                            search-placeholder="Search voices, languages or countries"
                        />
                    </div>
                </div>
                <div class="grid gap-2">
                    <Label>Goal of the call</Label
                    ><Input
                        v-model="form.objective"
                        placeholder="Find out if they want a demo and book a time"
                    />
                </div>
                <div class="grid gap-2">
                    <Label>Opening line</Label
                    ><Input
                        v-model="form.opening_line"
                        placeholder="Hello, this is Ada from Acme. Is now a good time?"
                    />
                </div>
            </form>
            <template #footer>
                <Button variant="ghost" @click="open = false">Cancel</Button>
                <Button
                    type="submit"
                    form="agent-form"
                    :disabled="form.processing"
                    class="rounded-full"
                    >Save agent</Button
                >
            </template>
        </AppModal>
    </div>
</template>
