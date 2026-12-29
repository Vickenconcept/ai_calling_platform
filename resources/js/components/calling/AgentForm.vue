<script setup lang="ts">
import type { InertiaForm } from '@inertiajs/vue3';
import {
    BookOpen,
    Check,
    ChevronDown,
    LoaderCircle,
    MessageSquareText,
    Play,
    Plus,
    SlidersHorizontal,
    Square,
    X,
} from '@lucide/vue';
import { computed, reactive, watch } from 'vue';
import AgentAvatar from '@/components/calling/AgentAvatar.vue';
import CountrySelect from '@/components/calling/CountrySelect.vue';
import SearchSelect from '@/components/calling/SearchSelect.vue';
import SelectField from '@/components/calling/SelectField.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useVoiceGroups } from '@/composables/useVoiceGroups';
import { useVoiceSample } from '@/composables/useVoiceSample';
import { persona } from '@/lib/agentPersonas';
import type { AgentFields, AgentTemplate, VoiceProfile } from '@/types';

const props = defineProps<{
    templates: Record<string, AgentTemplate>;
    industryOptions: { value: string; label: string }[];
    voiceProfiles: VoiceProfile[];
    countryLanguages: Record<string, string[]>;
}>();
const form = defineModel<InertiaForm<AgentFields>>('form', { required: true });
const country = defineModel<string>('country', { required: true });

const sample = useVoiceSample();
const { groups, suggested } = useVoiceGroups(
    () => props.voiceProfiles,
    () => props.countryLanguages,
    country,
);
// Browsing another country preselects its voice; the user can still pick any.
watch(country, () => {
    if (country.value !== 'ALL') {
        form.value.voice_profile_id = suggested.value;
    }
});

const tones = [
    { value: 'professional', label: 'Professional' },
    { value: 'friendly', label: 'Friendly' },
    { value: 'consultative', label: 'Consultative' },
    { value: 'energetic', label: 'Energetic' },
];
const speeds = [
    { value: 'slow', label: 'Slow' },
    { value: 'normal', label: 'Normal' },
    { value: 'fast', label: 'Fast' },
];

const industry = defineModel<string>('industry', { required: true });
// Another field of work brings other words: untouched text follows it.
watch(
    () => props.templates,
    (next, before) =>
        swap(before[form.value.use_case], next[form.value.use_case]),
);

function pick(key: string) {
    swap(props.templates[form.value.use_case], props.templates[key]);
    form.value.use_case = key;
}

function swap(before: AgentTemplate | undefined, next: AgentTemplate) {
    // Words the user wrote stay; only untouched starting text is swapped.
    const untouched = (value: string, original?: string) =>
        !value.trim() || value === original;

    if (untouched(form.value.objective, before?.objective)) {
        form.value.objective = next.objective;
    }

    if (untouched(form.value.opening_line, before?.opening_line)) {
        form.value.opening_line = next.opening_line;
    }

    if (
        !form.value.questions.some((q) => q.trim()) ||
        JSON.stringify(form.value.questions) ===
            JSON.stringify(before?.questions)
    ) {
        form.value.questions = [...next.questions];
    }

    if (untouched(form.value.facts, before?.facts.join('\n'))) {
        form.value.facts = next.facts.join('\n');
    }

    if (untouched(form.value.restrictions, before?.restrictions)) {
        form.value.restrictions = next.restrictions;
    }
}

const preview = computed(() =>
    form.value.opening_line
        .replaceAll('{{agent_name}}', form.value.name.trim() || 'your agent')
        .replaceAll(
            '{{business_name}}',
            form.value.business_name.trim() || 'your business',
        )
        .replaceAll('{{contact_name}}', 'Sam')
        .replaceAll('{{company}}', 'their company'),
);
const questionCount = computed(
    () => form.value.questions.filter((q) => q.trim()).length,
);
const factCount = computed(
    () => form.value.facts.split('\n').filter((f) => f.trim()).length,
);

const open = reactive({ script: false, knowledge: false, more: false });
// Open the folded section that holds a field with a problem.
watch(
    () => Object.keys(form.value.errors),
    (keys) => {
        const has = (...names: string[]) =>
            keys.some((k) => names.some((n) => k.startsWith(n)));
        open.script ||= has('opening_line', 'objective', 'qualification');
        open.knowledge ||= has('knowledge', 'restrictions');
        open.more ||= has('transfer_number');
    },
);

const chip = (active: boolean) => [
    'rounded-full border px-3.5 py-1.5 text-sm font-medium transition',
    active
        ? 'border-primary bg-primary text-primary-foreground shadow-sm'
        : 'bg-card text-foreground/70 hover:border-primary/40 hover:text-foreground',
];
const textarea =
    'w-full rounded-lg border bg-card px-3 py-2 text-sm font-normal outline-none focus:border-primary focus:ring-2 focus:ring-primary/20';
</script>

<template>
    <div class="space-y-6">
        <section>
            <h2 class="mb-3 text-lg font-semibold">
                What should your agent do?
            </h2>
            <div class="mb-3 grid max-w-xs gap-1.5">
                <Label>Field of work</Label>
                <SelectField v-model="industry" :options="industryOptions" />
            </div>
            <div
                role="radiogroup"
                aria-label="Agent type"
                class="grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-7"
            >
                <button
                    v-for="(t, key) in templates"
                    :key="key"
                    type="button"
                    role="radio"
                    :aria-checked="form.use_case === key"
                    class="group relative flex flex-col items-center overflow-hidden rounded-2xl border bg-card p-4 text-center shadow-sm transition duration-200 hover:-translate-y-0.5 hover:shadow-lg focus-visible:ring-2 focus-visible:ring-primary"
                    :class="
                        form.use_case === key
                            ? 'border-primary shadow-lg ring-2 ring-primary/30'
                            : 'hover:border-primary/40'
                    "
                    @click="pick(String(key))"
                >
                    <span
                        class="pointer-events-none absolute inset-x-0 top-0 h-24 bg-gradient-to-b to-transparent"
                        :class="persona(String(key)).glow"
                    />
                    <span
                        v-if="form.use_case === key"
                        class="absolute top-2 right-2 flex size-5 items-center justify-center rounded-full bg-primary text-primary-foreground"
                        ><Check class="size-3.5"
                    /></span>
                    <AgentAvatar
                        :template="String(key)"
                        :country="country"
                        class="relative size-16 transition duration-300 group-hover:scale-105"
                    />
                    <span class="relative mt-3 text-sm font-semibold">{{
                        t.label
                    }}</span>
                    <span class="relative mt-1 text-xs text-muted-foreground">{{
                        t.tagline || persona(String(key)).tagline
                    }}</span>
                </button>
            </div>
        </section>

        <div class="grid gap-4 lg:grid-cols-5">
            <section class="space-y-4 surface p-6 lg:col-span-3">
                <h2 class="text-lg font-semibold">Make it yours</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="agent-name">Agent name</Label>
                        <Input
                            id="agent-name"
                            v-model="form.name"
                            placeholder="e.g. Ada"
                        />
                        <p
                            v-if="form.errors.name"
                            class="text-sm text-destructive"
                        >
                            {{ form.errors.name }}
                        </p>
                    </div>
                    <div class="grid gap-2">
                        <Label for="agent-business">Business name</Label>
                        <Input
                            id="agent-business"
                            v-model="form.business_name"
                            placeholder="e.g. Acme Ltd"
                        />
                        <p
                            v-if="form.errors.business_name"
                            class="text-sm text-destructive"
                        >
                            {{ form.errors.business_name }}
                        </p>
                    </div>
                </div>
                <div class="grid gap-4 sm:grid-cols-5">
                    <div class="grid gap-2 sm:col-span-2">
                        <Label>Country you call</Label>
                        <CountrySelect v-model="country" allow-all />
                    </div>
                    <div class="grid gap-2 sm:col-span-3">
                        <Label>Voice</Label>
                        <div class="flex items-center gap-2">
                            <div class="min-w-0 flex-1">
                                <SearchSelect
                                    v-model="form.voice_profile_id"
                                    :groups="groups"
                                    search-placeholder="Search voices, languages or countries"
                                    previewable
                                    :previewing="sample.playing.value"
                                    :preview-loading="sample.loading.value"
                                    @preview="sample.toggle"
                                />
                            </div>
                            <Button
                                v-if="form.voice_profile_id"
                                type="button"
                                variant="outline"
                                class="shrink-0 rounded-full"
                                :aria-label="
                                    sample.playing.value ===
                                    form.voice_profile_id
                                        ? 'Stop the sample'
                                        : 'Hear this voice'
                                "
                                @click="sample.toggle(form.voice_profile_id)"
                            >
                                <LoaderCircle
                                    v-if="
                                        sample.loading.value ===
                                        form.voice_profile_id
                                    "
                                    class="animate-spin"
                                />
                                <Square
                                    v-else-if="
                                        sample.playing.value ===
                                        form.voice_profile_id
                                    "
                                    class="fill-current"
                                />
                                <Play v-else class="fill-current" />
                                {{
                                    sample.playing.value ===
                                    form.voice_profile_id
                                        ? 'Stop'
                                        : 'Hear it'
                                }}
                            </Button>
                        </div>
                        <p
                            v-if="sample.message.value"
                            class="text-sm text-muted-foreground"
                        >
                            {{ sample.message.value }}
                        </p>
                    </div>
                </div>
                <div>
                    <div class="mb-2 text-sm font-medium">Tone</div>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="t in tones"
                            :key="t.value"
                            type="button"
                            :aria-pressed="form.personality === t.value"
                            :class="chip(form.personality === t.value)"
                            @click="form.personality = t.value"
                        >
                            {{ t.label }}
                        </button>
                    </div>
                </div>
            </section>

            <aside
                class="relative flex flex-col overflow-hidden rounded-2xl bg-gradient-to-br from-slate-900 via-slate-900 to-blue-950 p-6 text-white shadow-lg lg:col-span-2"
            >
                <div
                    class="pointer-events-none absolute -top-16 -right-16 size-48 rounded-full bg-blue-500/25 blur-3xl"
                />
                <div class="relative flex items-center gap-3">
                    <AgentAvatar
                        :template="form.use_case"
                        :country="country"
                        class="size-14 ring-white/20"
                    />
                    <div class="min-w-0">
                        <div class="truncate font-semibold">
                            {{ form.name.trim() || 'Your agent' }}
                        </div>
                        <div class="truncate text-xs text-white/60">
                            {{ templates[form.use_case]?.label }}
                        </div>
                    </div>
                </div>
                <div
                    class="relative mt-6 text-xs font-medium tracking-wide text-white/50 uppercase"
                >
                    First thing they hear
                </div>
                <p
                    class="relative mt-2 rounded-2xl rounded-tl-sm bg-white/10 p-4 text-sm leading-relaxed ring-1 ring-white/10"
                    aria-live="polite"
                >
                    {{
                        preview ||
                        'Add an opening line under Script to choose the first words.'
                    }}
                </p>
            </aside>
        </div>

        <div class="divide-y overflow-hidden surface">
            <div>
                <button
                    type="button"
                    class="flex w-full items-center gap-3 p-4 text-left hover:bg-muted/50"
                    :aria-expanded="open.script"
                    @click="open.script = !open.script"
                >
                    <span
                        class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary"
                        ><MessageSquareText class="size-4"
                    /></span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm font-semibold">Script</span>
                        <span class="block text-xs text-muted-foreground"
                            >Ready to use · {{ questionCount }} questions</span
                        >
                    </span>
                    <ChevronDown
                        class="size-4 shrink-0 transition-transform"
                        :class="{ 'rotate-180': open.script }"
                    />
                </button>
                <div v-show="open.script" class="space-y-4 px-4 pb-4">
                    <label class="grid gap-2 text-sm font-medium">
                        Opening line
                        <textarea
                            v-model="form.opening_line"
                            placeholder="e.g. Hello, this is Ada from Bright Clinic. Is this a good time to talk?"
                            rows="2"
                            :class="textarea"
                        />
                    </label>
                    <label class="grid gap-2 text-sm font-medium">
                        Goal of the call
                        <textarea
                            v-model="form.objective"
                            placeholder="e.g. Remind patients about their visit and book a new time if they cannot make it."
                            rows="2"
                            :class="textarea"
                        />
                    </label>
                    <div class="space-y-2">
                        <div class="text-sm font-medium">Questions it asks</div>
                        <div
                            v-for="(_, i) in form.questions"
                            :key="i"
                            class="flex gap-2"
                        >
                            <Input
                                v-model="form.questions[i]"
                                placeholder="e.g. How have you been?"
                                :aria-label="`Question ${i + 1}`"
                            />
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                :aria-label="`Remove question ${i + 1}`"
                                @click="form.questions.splice(i, 1)"
                                ><X
                            /></Button>
                        </div>
                        <button
                            v-if="form.questions.length < 12"
                            type="button"
                            class="flex items-center gap-1 text-sm font-medium text-primary"
                            @click="form.questions.push('')"
                        >
                            <Plus class="size-4" />Add question
                        </button>
                    </div>
                </div>
            </div>

            <div>
                <button
                    type="button"
                    class="flex w-full items-center gap-3 p-4 text-left hover:bg-muted/50"
                    :aria-expanded="open.knowledge"
                    @click="open.knowledge = !open.knowledge"
                >
                    <span
                        class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary"
                        ><BookOpen class="size-4"
                    /></span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm font-semibold"
                            >What it knows about your business</span
                        >
                        <span class="block text-xs text-muted-foreground">{{
                            factCount
                                ? `${factCount} facts added`
                                : 'Recommended · hours, prices, services'
                        }}</span>
                    </span>
                    <ChevronDown
                        class="size-4 shrink-0 transition-transform"
                        :class="{ 'rotate-180': open.knowledge }"
                    />
                </button>
                <div v-show="open.knowledge" class="space-y-4 px-4 pb-4">
                    <label class="grid gap-2 text-sm font-medium">
                        Facts, one per line
                        <textarea
                            v-model="form.facts"
                            rows="5"
                            :class="textarea"
                            placeholder="We open 9 to 6, Monday to Saturday"
                        />
                    </label>
                    <label class="grid gap-2 text-sm font-medium">
                        Never say or promise
                        <textarea
                            v-model="form.restrictions"
                            rows="2"
                            :class="textarea"
                            placeholder="Never promise a discount"
                        />
                    </label>
                </div>
            </div>

            <div>
                <button
                    type="button"
                    class="flex w-full items-center gap-3 p-4 text-left hover:bg-muted/50"
                    :aria-expanded="open.more"
                    @click="open.more = !open.more"
                >
                    <span
                        class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary"
                        ><SlidersHorizontal class="size-4"
                    /></span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm font-semibold"
                            >More options</span
                        >
                        <span class="block text-xs text-muted-foreground"
                            >Speaking speed and transfer to a person</span
                        >
                    </span>
                    <ChevronDown
                        class="size-4 shrink-0 transition-transform"
                        :class="{ 'rotate-180': open.more }"
                    />
                </button>
                <div
                    v-show="open.more"
                    class="grid gap-4 px-4 pb-4 md:grid-cols-2"
                >
                    <div>
                        <div class="mb-2 text-sm font-medium">
                            Speaking speed
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="s in speeds"
                                :key="s.value"
                                type="button"
                                :aria-pressed="form.speaking_speed === s.value"
                                :class="chip(form.speaking_speed === s.value)"
                                @click="form.speaking_speed = s.value"
                            >
                                {{ s.label }}
                            </button>
                        </div>
                    </div>
                    <div class="grid gap-2">
                        <Label for="agent-transfer"
                            >Transfer calls to (optional)</Label
                        >
                        <Input
                            id="agent-transfer"
                            v-model="form.transfer_number"
                            placeholder="+14155550100"
                        />
                    </div>
                </div>
            </div>
        </div>

        <p
            v-for="(message, key) in form.errors"
            :key="key"
            role="alert"
            class="text-sm text-destructive"
        >
            {{ message }}
        </p>
    </div>
</template>
