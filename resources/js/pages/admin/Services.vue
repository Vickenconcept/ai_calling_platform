<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    ArrowRight,
    AudioLines,
    Check,
    ChevronDown,
    CircleCheck,
    LoaderCircle,
    Mic,
    Phone,
    Play,
    Plug,
    Plus,
    Square,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import AppModal from '@/components/calling/AppModal.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import SectionTabs from '@/components/calling/SectionTabs.vue';
import SelectField from '@/components/calling/SelectField.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCallingNav } from '@/composables/useCallingNav';

const { adminTabs } = useCallingNav();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Platform', href: '/admin/numbers' }] },
});

type Provider = {
    key: string;
    label: string;
    mode: string;
    enabled: boolean;
    is_default: boolean;
    has_credentials: boolean;
    platform_configured: boolean;
};
type Choice = {
    key: string;
    label: string;
    ready: boolean;
    covers: string | null;
    backup: boolean;
};
const props = defineProps<{
    workspace: number;
    workspaces: { id: number; name: string }[];
    voiceProviders: Provider[];
    telephonyProviders: Provider[];
    webhookBase: string | null;
    mainCarrier: string;
    mainVoice: string;
    connections: {
        id: number;
        e164: string;
        country: string | null;
        shared: boolean;
        status: string;
        carrier: string;
        voice: string;
    }[];
    importedVoices: { id: string; name: string; note: string }[];
    libraryReady: boolean;
    missingStarterVoices: string[];
    retellReady: boolean;
    numberCarriers: {
        choices: Choice[];
        rules: { country: string; label: string; ready: boolean }[];
    };
}>();

const carrierError = ref('');
const useCarrier = (carrier: string) =>
    router.put(
        '/admin/services/carrier',
        { carrier },
        {
            preserveScroll: true,
            onSuccess: () => (carrierError.value = ''),
            onError: (errors) => (carrierError.value = errors.carrier),
        },
    );
const voiceError = ref('');
const importing = ref(false);
const importError = ref('');
type LibraryVoice = {
    voice_id: string;
    owner: string;
    name: string;
    gender: string;
    accent: string;
    description: string;
    preview_url: string | null;
};
const countries = [
    { value: 'any', label: 'Any country' },
    { value: 'nigerian', label: 'Nigeria' },
    { value: 'ghanaian', label: 'Ghana' },
    { value: 'kenyan', label: 'Kenya' },
    { value: 'south african', label: 'South Africa' },
    { value: 'british', label: 'United Kingdom' },
    { value: 'american', label: 'United States' },
    { value: 'canadian', label: 'Canada' },
    { value: 'australian', label: 'Australia' },
    { value: 'indian', label: 'India' },
];
// Nothing is chosen at first: the library is only searched when asked.
const country = ref('');
const gender = ref('any');
const found = ref<LibraryVoice[]>([]);
const searching = ref(false);
const searchNote = ref('');
const adding = ref('');
const added = ref<string[]>([]);
const searchVoices = async () => {
    searching.value = true;
    searchNote.value = '';

    try {
        const params = new URLSearchParams();

        if (country.value !== 'any') {
            params.set('q', country.value);
        }

        if (gender.value !== 'any') {
            params.set('gender', gender.value);
        }

        const res = await fetch(`/admin/services/voices/search?${params}`, {
            headers: { Accept: 'application/json' },
        });
        const body = await res.json();
        found.value = body.voices ?? [];
        searchNote.value =
            body.message ??
            (found.value.length ? '' : 'No voices match. Try another word.');
    } catch {
        found.value = [];
        searchNote.value = 'The search could not be reached. Try again.';
    } finally {
        searching.value = false;
    }
};
// Picking a country or a voice type shows its voices straight away.
watch([country, gender], () => {
    if (country.value) {
        void searchVoices();
    }
});
const playing = ref('');
let sample: HTMLAudioElement | null = null;
const play = (voice: LibraryVoice) => {
    sample?.pause();

    if (!voice.preview_url || playing.value === voice.voice_id) {
        playing.value = '';

        return;
    }

    sample = new Audio(voice.preview_url);
    sample.onended = () => (playing.value = '');
    playing.value = voice.voice_id;
    void sample.play().catch(() => (playing.value = ''));
};
// A sample must not keep playing once the voices are folded away.
const stopWhenClosed = (event: Event) => {
    if (!(event.target as HTMLDetailsElement).open) {
        sample?.pause();
        playing.value = '';
    }
};
const addVoice = (voice: LibraryVoice) =>
    router.post(
        '/admin/services/voices',
        {
            voice_id: voice.voice_id,
            owner: voice.owner,
            name: voice.name,
            gender: voice.gender,
            accent: voice.accent,
        },
        {
            preserveScroll: true,
            onStart: () => (adding.value = voice.voice_id),
            onFinish: () => (adding.value = ''),
            onSuccess: () => {
                added.value.push(voice.voice_id);
                importError.value = '';
            },
            onError: (errors) => (importError.value = errors.voices),
        },
    );
const removeVoice = (id: string) =>
    router.delete(`/admin/services/voices/${id}`, { preserveScroll: true });
const importVoices = () =>
    router.post(
        '/admin/services/voices/import',
        {},
        {
            preserveScroll: true,
            onStart: () => (importing.value = true),
            onFinish: () => (importing.value = false),
            onSuccess: () => (importError.value = ''),
            onError: (errors) => (importError.value = errors.voices),
        },
    );
const useVoice = (voice: string) =>
    router.put(
        '/admin/services/voice',
        { voice },
        {
            preserveScroll: true,
            onSuccess: () => (voiceError.value = ''),
            onError: (errors) => (voiceError.value = errors.voice),
        },
    );
const backup = computed(() =>
    props.numberCarriers.choices.find((c) => c.backup),
);

const voiceLabel = computed(() =>
    props.voiceProviders.find((p) => p.key === props.mainVoice),
);
const carrierChoice = computed(() =>
    props.numberCarriers.choices.find((c) => c.key === props.mainCarrier),
);
const flow = computed(() => [
    {
        title: 'Phone carrier',
        icon: Phone,
        value: carrierChoice.value?.label ?? 'Not chosen',
        ready: carrierChoice.value?.ready ?? false,
        hint: props.numberCarriers.rules.length
            ? `Sells new numbers. ${props.numberCarriers.rules.map((r) => `${r.country}: ${r.label}`).join(', ')}.`
            : 'Sells new numbers.',
    },
    {
        title: 'AI voice service',
        icon: AudioLines,
        value: voiceLabel.value?.label ?? 'Not chosen',
        ready: voiceLabel.value?.platform_configured ?? false,
        hint: 'Talks on every call and listens.',
    },
    {
        title: 'Voices',
        icon: Mic,
        value:
            props.mainVoice === 'retell'
                ? props.importedVoices.length
                    ? 'Nigerian voices added'
                    : "Retell's own voices"
                : 'Built in',
        ready: props.mainVoice !== 'retell' || props.importedVoices.length > 0,
        hint:
            props.mainVoice === 'retell'
                ? props.importedVoices.length
                    ? "Nigerian calls use the voices you added. Every other country uses Retell's own voices."
                    : "Every country uses Retell's own voices. Add the Nigerian ones below."
                : 'The service brings its own voices.',
    },
]);
const choose = (id: string) => router.get('/admin/services', { workspace: id });
// A separate account needs one key; SignalWire needs several, so it is only ever the platform's.
const singleKey = (items: Provider[]) =>
    items.filter(
        (p) => !['signalwire', 'elevenlabs', 'africastalking'].includes(p.key),
    );
const groups = computed(() => [
    {
        kind: 'voice_agent',
        title: 'AI voice',
        items: singleKey(props.voiceProviders),
    },
    {
        kind: 'telephony',
        title: 'Phone carriers',
        items: singleKey(props.telephonyProviders),
    },
]);
const modes = [
    { value: 'managed', label: 'Platform account' },
    { value: 'byo', label: 'Separate account' },
];
const editing = ref<{ kind: string; provider: Provider } | null>(null);
const providerOpen = ref(false);
const providerForm = useForm({
    mode: 'managed',
    enabled: true,
    is_default: false,
    credentials: { api_key: '' },
});
const edit = (kind: string, provider: Provider) => {
    editing.value = { kind, provider };
    Object.assign(providerForm, {
        mode: provider.mode,
        enabled: provider.enabled,
        is_default: provider.is_default,
        credentials: { api_key: '' },
    });
    providerForm.clearErrors();
    providerOpen.value = true;
};
const saveProvider = () => {
    if (!editing.value) {
        return;
    }

    providerForm.put(
        `/admin/services/${props.workspace}/${editing.value.kind}/${editing.value.provider.key}`,
        { preserveScroll: true, onSuccess: () => (providerOpen.value = false) },
    );
};
</script>

<template>
    <Head title="Services" />
    <div class="flex flex-1 flex-col gap-6 p-4 sm:p-6">
        <PageHeader
            title="Platform"
            description="The voice and phone services behind the app. Customers never see this."
        />
        <div><SectionTabs :tabs="adminTabs" /></div>

        <section
            class="relative overflow-hidden surface p-6"
            aria-label="How calls connect right now"
        >
            <p class="text-sm font-medium text-muted-foreground">
                How calls connect right now
            </p>
            <div
                class="relative mt-4 grid items-stretch gap-3 lg:grid-cols-[1fr_auto_1fr_auto_1fr]"
            >
                <div
                    v-for="(node, i) in flow"
                    :key="node.title"
                    class="contents"
                >
                    <div
                        class="rounded-2xl border bg-background/70 p-4 backdrop-blur"
                    >
                        <div
                            class="flex items-center gap-2 text-sm text-muted-foreground"
                        >
                            <component
                                :is="node.icon"
                                class="size-4 text-primary"
                            />
                            {{ node.title }}
                        </div>
                        <p
                            class="mt-2 flex items-center gap-2 text-lg font-semibold"
                        >
                            <span
                                class="size-2 rounded-full"
                                :class="
                                    node.ready
                                        ? 'bg-emerald-500'
                                        : 'bg-amber-500'
                                "
                            />
                            {{ node.value }}
                        </p>
                        <p class="mt-1 text-sm text-muted-foreground">
                            {{ node.hint }}
                        </p>
                    </div>
                    <ArrowRight
                        v-if="i < flow.length - 1"
                        class="hidden size-5 self-center text-muted-foreground lg:block"
                    />
                </div>
            </div>
        </section>

        <section class="grid gap-3">
            <div>
                <h2 class="flex items-center gap-2 font-semibold">
                    <Plug class="size-4 text-primary" /> Numbers and what
                    answers them
                </h2>
                <p class="text-sm text-muted-foreground">
                    Each number belongs to a phone carrier and is answered by an
                    AI voice service.
                </p>
            </div>
            <div v-if="connections.length" class="overflow-hidden surface">
                <div
                    v-for="n in connections"
                    :key="n.id"
                    class="flex flex-wrap items-center gap-x-6 gap-y-2 border-b px-5 py-3.5 last:border-0"
                >
                    <div class="min-w-40">
                        <p class="font-medium tabular-nums">{{ n.e164 }}</p>
                        <p class="text-xs text-muted-foreground">
                            {{ n.country }} ·
                            {{
                                n.shared
                                    ? 'Shared by workspaces'
                                    : 'One workspace'
                            }}
                        </p>
                    </div>
                    <span class="flex items-center gap-2 text-sm">
                        <Phone class="size-4 text-muted-foreground" />
                        {{ n.carrier }}
                    </span>
                    <ArrowRight class="size-4 text-muted-foreground" />
                    <span class="flex items-center gap-2 text-sm">
                        <AudioLines class="size-4 text-muted-foreground" />
                        {{ n.voice }}
                    </span>
                    <span
                        class="ml-auto rounded-full px-2.5 py-0.5 text-xs font-medium"
                        :class="
                            n.status === 'active'
                                ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400'
                                : 'bg-muted text-muted-foreground'
                        "
                        >{{ n.status }}</span
                    >
                </div>
            </div>
            <p v-else class="surface p-5 text-sm text-muted-foreground">
                No numbers yet. They show up here when a workspace gets one.
            </p>
        </section>

        <section class="grid gap-3">
            <div>
                <h2 class="flex items-center gap-2 font-semibold">
                    <AudioLines class="size-4 text-primary" /> AI voice service
                </h2>
                <p class="text-sm text-muted-foreground">
                    Who talks on calls. If one stops working, switch to another
                    and agents move over by themselves.
                </p>
            </div>
            <div
                class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3"
                role="radiogroup"
                aria-label="Calls are answered and made by"
            >
                <button
                    v-for="p in voiceProviders"
                    :key="p.key"
                    type="button"
                    role="radio"
                    :aria-checked="p.key === mainVoice"
                    :disabled="!p.platform_configured && p.key !== mainVoice"
                    class="group flex flex-col gap-3 surface p-5 text-left transition disabled:cursor-not-allowed disabled:opacity-60"
                    :class="
                        p.key === mainVoice
                            ? 'bg-primary/5 ring-2 ring-primary'
                            : 'surface-hover'
                    "
                    @click="p.key !== mainVoice && useVoice(p.key)"
                >
                    <span class="flex items-center justify-between gap-2">
                        <span class="font-semibold">{{ p.label }}</span>
                        <span
                            v-if="p.key === mainVoice"
                            class="flex items-center gap-1 rounded-full bg-primary/10 px-2.5 py-0.5 text-xs font-medium text-primary"
                            ><CircleCheck class="size-3.5" /> In use</span
                        >
                        <span
                            v-else-if="!p.platform_configured"
                            class="rounded-full bg-muted px-2.5 py-0.5 text-xs text-muted-foreground"
                            >Keys missing</span
                        >
                        <span
                            v-else
                            class="rounded-full bg-muted px-2.5 py-0.5 text-xs text-muted-foreground group-hover:bg-primary/10 group-hover:text-primary"
                            >Switch to this</span
                        >
                    </span>
                    <span class="text-sm text-muted-foreground">
                        {{
                            p.platform_configured
                                ? 'Connected and ready.'
                                : 'Add its keys to the server settings first.'
                        }}
                    </span>
                </button>
            </div>
            <p v-if="voiceError" role="alert" class="text-sm text-destructive">
                {{ voiceError }}
            </p>

            <details
                v-if="mainVoice === 'retell'"
                class="group surface p-5"
                @toggle="stopWhenClosed"
            >
                <summary
                    class="flex cursor-pointer list-none items-center justify-between gap-4 [&::-webkit-details-marker]:hidden"
                >
                    <span class="grid gap-1">
                        <span class="font-semibold">Voices on Retell</span>
                        <span class="max-w-2xl text-sm text-muted-foreground">
                            Retell's own voices are always there. Add more from
                            the ElevenLabs library and they show up in the voice
                            list when someone builds an agent.
                        </span>
                    </span>
                    <ChevronDown
                        class="size-5 shrink-0 text-muted-foreground transition-transform duration-200 group-open:rotate-180"
                    />
                </summary>

                <div class="mt-6 grid gap-6">
                    <div class="grid gap-2">
                        <p class="text-sm font-medium">Voices you added</p>
                        <ul
                            v-if="importedVoices.length"
                            class="grid gap-2 sm:grid-cols-2"
                        >
                            <li
                                v-for="v in importedVoices"
                                :key="v.id"
                                class="flex items-center justify-between gap-3 rounded-xl border bg-background/60 px-4 py-3 text-sm"
                            >
                                <span class="grid">
                                    <span class="font-medium">{{
                                        v.name
                                    }}</span>
                                    <span
                                        class="text-xs text-muted-foreground"
                                        >{{ v.note }}</span
                                    >
                                </span>
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    @click="removeVoice(v.id)"
                                    >Remove</Button
                                >
                            </li>
                        </ul>
                        <p v-else class="text-sm text-muted-foreground">
                            None yet.
                        </p>
                        <div
                            v-if="missingStarterVoices.length"
                            class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-dashed px-4 py-3 text-sm"
                        >
                            <span class="text-muted-foreground"
                                >Nigerian starter voices not added:
                                <span class="font-medium text-foreground">{{
                                    missingStarterVoices.join(', ')
                                }}</span></span
                            >
                            <Button
                                variant="outline"
                                size="sm"
                                :disabled="importing || !retellReady"
                                @click="importVoices"
                            >
                                {{ importing ? 'Adding…' : 'Add them' }}
                            </Button>
                        </div>
                    </div>

                    <div class="grid gap-3">
                        <p class="text-sm font-medium">Find a new voice</p>
                        <p
                            v-if="!libraryReady"
                            class="rounded-xl border border-dashed px-4 py-3 text-sm text-muted-foreground"
                        >
                            Searching needs the ElevenLabs keys in the server
                            settings.
                        </p>
                        <template v-else>
                            <form
                                class="grid gap-2 sm:grid-cols-[1fr_9rem_auto]"
                                @submit.prevent="searchVoices"
                            >
                                <SelectField
                                    v-model="country"
                                    :options="countries"
                                    placeholder="Choose a country"
                                />
                                <SelectField
                                    v-model="gender"
                                    :options="[
                                        { value: 'any', label: 'Any voice' },
                                        { value: 'female', label: 'Female' },
                                        { value: 'male', label: 'Male' },
                                    ]"
                                />
                                <Button
                                    type="submit"
                                    :disabled="searching || !country"
                                >
                                    {{ searching ? 'Searching…' : 'Search' }}
                                </Button>
                            </form>
                            <p
                                v-if="searchNote"
                                class="text-sm text-muted-foreground"
                            >
                                {{ searchNote }}
                            </p>
                            <ul
                                v-if="searching && !found.length"
                                class="grid gap-2"
                            >
                                <li
                                    v-for="n in 4"
                                    :key="n"
                                    class="h-[66px] animate-pulse rounded-xl border bg-muted/60"
                                />
                            </ul>
                            <ul
                                v-else-if="found.length"
                                class="grid gap-2 transition-opacity duration-200"
                                :class="{ 'opacity-60': searching }"
                            >
                                <li
                                    v-for="(v, i) in found"
                                    :key="v.voice_id"
                                    class="flex animate-rise items-center gap-3 rounded-xl border bg-background/60 px-3 py-3 text-sm transition-all duration-300 hover:border-primary/40 hover:shadow-sm"
                                    :class="{
                                        'border-primary/50 bg-primary/5 shadow-sm':
                                            playing === v.voice_id,
                                    }"
                                    :style="{ '--i': i }"
                                >
                                    <button
                                        type="button"
                                        class="grid size-10 shrink-0 place-items-center rounded-full transition-all duration-200 active:scale-90 disabled:cursor-not-allowed disabled:opacity-40"
                                        :class="
                                            playing === v.voice_id
                                                ? 'bg-primary text-primary-foreground shadow-xs'
                                                : 'bg-primary/10 text-primary hover:bg-primary/20'
                                        "
                                        :disabled="!v.preview_url"
                                        :aria-label="
                                            playing === v.voice_id
                                                ? `Stop ${v.name}`
                                                : `Play ${v.name}`
                                        "
                                        @click="play(v)"
                                    >
                                        <Square
                                            v-if="playing === v.voice_id"
                                            class="size-3.5 fill-current"
                                        />
                                        <Play
                                            v-else
                                            class="size-4 fill-current"
                                        />
                                    </button>
                                    <span class="grid min-w-0 flex-1">
                                        <span class="truncate font-medium">{{
                                            v.name
                                        }}</span>
                                        <span
                                            class="text-xs text-muted-foreground"
                                            >{{ v.gender }} · {{ v.accent }}
                                            <template v-if="v.description"
                                                >· {{ v.description }}</template
                                            ></span
                                        >
                                    </span>
                                    <span
                                        v-if="playing === v.voice_id"
                                        class="eq"
                                        aria-hidden="true"
                                    >
                                        <i /><i /><i /><i /><i />
                                    </span>
                                    <Button
                                        size="sm"
                                        :variant="
                                            added.includes(v.voice_id)
                                                ? 'secondary'
                                                : 'outline'
                                        "
                                        class="min-w-20 rounded-full transition-all duration-300"
                                        :disabled="
                                            !!adding ||
                                            added.includes(v.voice_id) ||
                                            !retellReady
                                        "
                                        @click="addVoice(v)"
                                    >
                                        <LoaderCircle
                                            v-if="adding === v.voice_id"
                                            class="animate-spin"
                                        />
                                        <Check
                                            v-else-if="
                                                added.includes(v.voice_id)
                                            "
                                            class="animate-rise text-emerald-600"
                                        />
                                        <Plus v-else />
                                        {{
                                            added.includes(v.voice_id)
                                                ? 'Added'
                                                : adding === v.voice_id
                                                  ? 'Adding'
                                                  : 'Add'
                                        }}
                                    </Button>
                                </li>
                            </ul>
                        </template>
                    </div>
                    <p
                        v-if="importError"
                        role="alert"
                        class="text-sm text-destructive"
                    >
                        {{ importError }}
                    </p>
                </div>
            </details>
        </section>

        <section class="grid gap-3">
            <div>
                <h2 class="flex items-center gap-2 font-semibold">
                    <Phone class="size-4 text-primary" /> Phone carriers for new
                    numbers
                </h2>
                <p class="text-sm text-muted-foreground">
                    Who sells a number when a workspace gets a new one. Numbers
                    already bought stay where they are.
                </p>
            </div>
            <div
                class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3"
                role="radiogroup"
                aria-label="New numbers come from"
            >
                <button
                    v-for="c in numberCarriers.choices"
                    :key="c.key"
                    type="button"
                    role="radio"
                    :aria-checked="c.key === mainCarrier"
                    :disabled="!c.ready && c.key !== mainCarrier"
                    class="group flex flex-col gap-3 surface p-5 text-left transition disabled:cursor-not-allowed disabled:opacity-60"
                    :class="
                        c.key === mainCarrier
                            ? 'bg-primary/5 ring-2 ring-primary'
                            : 'surface-hover'
                    "
                    @click="c.key !== mainCarrier && useCarrier(c.key)"
                >
                    <span class="flex items-center justify-between gap-2">
                        <span class="font-semibold">{{ c.label }}</span>
                        <span
                            v-if="c.key === mainCarrier"
                            class="flex items-center gap-1 rounded-full bg-primary/10 px-2.5 py-0.5 text-xs font-medium text-primary"
                            ><CircleCheck class="size-3.5" /> In use</span
                        >
                        <span
                            v-else-if="!c.ready"
                            class="rounded-full bg-muted px-2.5 py-0.5 text-xs text-muted-foreground"
                            >Keys missing</span
                        >
                        <span
                            v-else
                            class="rounded-full bg-muted px-2.5 py-0.5 text-xs text-muted-foreground group-hover:bg-primary/10 group-hover:text-primary"
                            >Switch to this</span
                        >
                    </span>
                    <span class="text-sm text-muted-foreground">
                        {{
                            c.covers
                                ? `Sells numbers in ${c.covers}.`
                                : 'Sells numbers in most countries.'
                        }}
                    </span>
                </button>
            </div>
            <p
                v-if="carrierError"
                role="alert"
                class="text-sm text-destructive"
            >
                {{ carrierError }}
            </p>
            <div
                v-if="
                    numberCarriers.rules.length ||
                    (backup && backup.key !== mainCarrier)
                "
                class="flex flex-wrap gap-2"
            >
                <span
                    v-for="r in numberCarriers.rules"
                    :key="r.country"
                    class="rounded-full border px-3 py-1 text-sm text-muted-foreground"
                    >{{ r.country }} always uses
                    <span class="font-medium text-foreground">{{
                        r.label
                    }}</span>
                    <span v-if="!r.ready"> (needs its keys)</span></span
                >
                <span
                    v-if="backup && backup.key !== mainCarrier"
                    class="rounded-full border px-3 py-1 text-sm text-muted-foreground"
                    >Other countries use
                    <span class="font-medium text-foreground">{{
                        backup.label
                    }}</span></span
                >
            </div>
        </section>

        <details class="surface p-5">
            <summary class="cursor-pointer font-semibold">
                Advanced: a separate account for one workspace
            </summary>
            <div class="mt-4 grid gap-4">
                <p class="text-sm text-muted-foreground">
                    Only for a customer who brings their own account. Normal use
                    needs nothing here. Incoming results are
                    {{
                        webhookBase
                            ? `sent to ${webhookBase}`
                            : 'not set up yet'
                    }}.
                </p>
                <div class="grid max-w-md gap-2">
                    <Label>Workspace</Label>
                    <SelectField
                        :model-value="String(workspace)"
                        :options="
                            workspaces.map((w) => ({
                                value: String(w.id),
                                label: w.name,
                            }))
                        "
                        @update:model-value="choose"
                    />
                </div>
                <div v-for="g in groups" :key="g.kind" class="grid gap-2">
                    <p class="text-sm font-medium">{{ g.title }}</p>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            v-for="p in g.items"
                            :key="p.key"
                            variant="outline"
                            size="sm"
                            @click="edit(g.kind, p)"
                        >
                            {{ p.label }}
                            <span class="text-muted-foreground">{{
                                p.mode === 'byo' ? 'own account' : 'platform'
                            }}</span>
                        </Button>
                    </div>
                </div>
            </div>
        </details>

        <AppModal
            v-model:open="providerOpen"
            :title="editing?.provider.label ?? 'Provider'"
        >
            <div class="grid gap-4">
                <div class="grid gap-2">
                    <Label>Account</Label
                    ><SelectField
                        v-model="providerForm.mode"
                        :options="modes"
                    />
                </div>
                <div
                    v-if="providerForm.mode === 'byo'"
                    class="grid animate-rise gap-2"
                >
                    <Label
                        >API key
                        {{
                            editing?.provider.has_credentials
                                ? '(saved: leave blank to keep)'
                                : ''
                        }}</Label
                    >
                    <Input
                        v-model="providerForm.credentials.api_key"
                        placeholder="Paste the key here"
                        type="password"
                        autocomplete="off"
                    />
                </div>
            </div>
            <template #footer>
                <Button variant="ghost" @click="providerOpen = false"
                    >Cancel</Button
                >
                <Button
                    class="rounded-full"
                    :disabled="providerForm.processing"
                    @click="saveProvider"
                    >Save</Button
                >
            </template>
        </AppModal>
    </div>
</template>

<style scoped>
/* Five bars that bounce while a voice sample plays. */
.eq {
    display: inline-flex;
    align-items: flex-end;
    gap: 2px;
    height: 18px;
}
.eq i {
    width: 3px;
    height: 100%;
    border-radius: 2px;
    background: var(--color-primary);
    transform-origin: bottom;
    animation: eq-bounce 0.9s ease-in-out infinite;
}
.eq i:nth-child(2) {
    animation-delay: -0.2s;
}
.eq i:nth-child(3) {
    animation-delay: -0.5s;
}
.eq i:nth-child(4) {
    animation-delay: -0.1s;
}
.eq i:nth-child(5) {
    animation-delay: -0.7s;
}
@keyframes eq-bounce {
    0%,
    100% {
        transform: scaleY(0.25);
    }
    50% {
        transform: scaleY(1);
    }
}
@media (prefers-reduced-motion: reduce) {
    .eq i {
        animation: none;
        transform: scaleY(0.6);
    }
}
</style>
