<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import {
    BookOpen,
    Check,
    Copy,
    Eye,
    KeyRound,
    Plus,
    ShieldAlert,
    Trash2,
    Zap,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import AppModal from '@/components/calling/AppModal.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import SectionTabs from '@/components/calling/SectionTabs.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCallingNav } from '@/composables/useCallingNav';
import { useTeamUrl } from '@/composables/useTeamUrl';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Setup & billing', href: '#' }] },
});

type Endpoint = {
    method: string;
    path: string;
    summary: string;
    fields: string[];
};
type Key = {
    id: number;
    name: string;
    hint: string | null;
    read_only: boolean;
    last_used_at: string | null;
    created_at: string;
};

const props = defineProps<{
    keys: Key[];
    baseUrl: string;
    workspace: string;
    canManage: boolean;
    reference: { title: string; endpoints: Endpoint[] }[];
}>();
const { teamUrl } = useTeamUrl();
const { setupTabs } = useCallingNav();
const page = usePage();

const createOpen = ref(false);
/** The key just made. It lives only here, so closing the window is the last time it can be copied. */
const shownKey = ref<string | null>(null);
const removing = ref<Key | null>(null);
const copied = ref('');
const language = ref<'curl' | 'javascript' | 'python'>('curl');
const group = ref(props.reference[0]?.title ?? '');

const form = useForm({ name: '', read_only: false });
const root = computed(() => `${props.baseUrl}/workspaces/${props.workspace}`);
const key = computed(() => shownKey.value ?? 'YOUR_API_KEY');
const samples = computed(() => ({
    curl: `curl ${root.value}/agents \\\n  -H "Authorization: Bearer ${key.value}"`,
    javascript: `const res = await fetch('${root.value}/agents', {\n  headers: { Authorization: 'Bearer ${key.value}' },\n});\nconst agents = await res.json();`,
    python: `import requests\n\nres = requests.get(\n    '${root.value}/agents',\n    headers={'Authorization': 'Bearer ${key.value}'},\n)\nagents = res.json()`,
}));
const activeGroup = computed(
    () => props.reference.find((g) => g.title === group.value)?.endpoints ?? [],
);

function openCreate() {
    form.reset();
    form.clearErrors();
    shownKey.value = null;
    createOpen.value = true;
}

const make = () =>
    form.post(teamUrl('/calling/developers/keys'), {
        preserveScroll: true,
        onSuccess: () => {
            shownKey.value = (page.props.flash?.api_key as string) ?? null;
        },
    });

function closeCreate(value: boolean) {
    createOpen.value = value;

    if (!value) {
        shownKey.value = null;
    }
}

const confirmRemove = () => {
    if (!removing.value) {
        return;
    }

    router.delete(teamUrl(`/calling/developers/keys/${removing.value.id}`), {
        preserveScroll: true,
        onSuccess: () => (removing.value = null),
    });
};

async function copy(text: string, mark: string) {
    try {
        await navigator.clipboard.writeText(text);
        copied.value = mark;
        setTimeout(() => (copied.value = ''), 1500);
    } catch {
        // The text can still be selected by hand.
    }
}

/** Fixed locale and zone, so the server and the browser print the same text. */
const dateFormat = new Intl.DateTimeFormat('en-GB', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
});
const used = (value: string | null) =>
    value ? dateFormat.format(new Date(value)) : 'Never used';
const tone: Record<string, string> = {
    GET: 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400',
    POST: 'bg-sky-500/15 text-sky-600 dark:text-sky-400',
    PUT: 'bg-amber-500/15 text-amber-600 dark:text-amber-400',
    DELETE: 'bg-rose-500/15 text-rose-600 dark:text-rose-400',
};
</script>

<template>
    <Head title="Developers" />
    <div class="flex flex-1 flex-col gap-6 p-6">
        <PageHeader
            title="Setup & billing"
            description="Use your agents, calls and contacts from your own software."
        />
        <div><SectionTabs :tabs="setupTabs" /></div>

        <div
            class="grid items-start gap-6 xl:grid-cols-[minmax(0,5fr)_minmax(0,4fr)]"
        >
            <!-- Keys -->
            <section class="animate-rise overflow-hidden surface">
                <div class="flex flex-wrap items-center gap-4 p-6">
                    <span
                        class="flex size-11 items-center justify-center rounded-2xl bg-gradient-to-br from-primary/25 to-primary/5 text-primary"
                        ><KeyRound class="size-5"
                    /></span>
                    <div class="min-w-0 flex-1">
                        <h2 class="font-semibold">API keys</h2>
                        <p class="text-sm text-muted-foreground">
                            Let your own software use this workspace.
                        </p>
                    </div>
                    <Button
                        v-if="canManage"
                        class="rounded-full"
                        @click="openCreate"
                        ><Plus />Create key</Button
                    >
                </div>

                <div
                    v-if="!keys.length"
                    class="border-t px-6 py-12 text-center"
                >
                    <span
                        class="mx-auto flex size-14 items-center justify-center rounded-full bg-muted text-muted-foreground"
                        ><KeyRound class="size-6"
                    /></span>
                    <p class="mt-3 font-medium">No keys yet</p>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{
                            canManage
                                ? 'Create one to start using the API.'
                                : 'Ask an owner or admin of this workspace to create one.'
                        }}
                    </p>
                </div>
                <ul v-else class="divide-y border-t">
                    <li
                        v-for="k in keys"
                        :key="k.id"
                        class="flex flex-wrap items-center gap-4 px-6 py-4 transition-colors hover:bg-muted/40"
                    >
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-medium">{{ k.name }}</span>
                                <span
                                    class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium"
                                    :class="
                                        k.read_only
                                            ? 'bg-muted text-muted-foreground'
                                            : 'bg-primary/10 text-primary'
                                    "
                                >
                                    <Eye v-if="k.read_only" class="size-3" />
                                    <Zap v-else class="size-3" />
                                    {{
                                        k.read_only
                                            ? 'Read only'
                                            : 'Full access'
                                    }}
                                </span>
                            </div>
                            <div class="mt-1 text-xs text-muted-foreground">
                                <code>acp_••••{{ k.hint }}</code>
                                · {{ used(k.last_used_at) }}
                            </div>
                        </div>
                        <Button
                            v-if="canManage"
                            variant="ghost"
                            size="icon"
                            class="rounded-full text-muted-foreground hover:text-destructive"
                            :aria-label="`Remove ${k.name}`"
                            @click="removing = k"
                            ><Trash2
                        /></Button>
                    </li>
                </ul>
            </section>

            <!-- Quick start -->
            <section
                class="animate-rise overflow-hidden surface"
                style="animation-delay: 60ms"
            >
                <div class="flex items-center gap-3 p-6 pb-4">
                    <span
                        class="flex size-11 items-center justify-center rounded-2xl bg-gradient-to-br from-emerald-500/25 to-emerald-500/5 text-emerald-600"
                        ><Zap class="size-5"
                    /></span>
                    <div>
                        <h2 class="font-semibold">Quick start</h2>
                        <p class="text-sm text-muted-foreground">
                            Send your key with every request.
                        </p>
                    </div>
                </div>
                <div class="px-6 pb-6">
                    <div
                        class="flex flex-wrap items-center gap-2 rounded-xl bg-muted/60 px-3 py-2 text-xs"
                    >
                        <span class="text-muted-foreground">Base address</span>
                        <code class="min-w-0 flex-1 break-all">{{ root }}</code>
                        <button
                            type="button"
                            class="rounded-md p-1 text-muted-foreground hover:text-foreground"
                            aria-label="Copy the address"
                            @click="copy(root, 'root')"
                        >
                            <Check
                                v-if="copied === 'root'"
                                class="size-4 text-emerald-500"
                            /><Copy v-else class="size-4" />
                        </button>
                    </div>

                    <div
                        class="mt-4 overflow-hidden rounded-xl bg-zinc-950 text-zinc-100"
                    >
                        <div
                            class="flex items-center gap-1 border-b border-white/10 px-2 py-1.5"
                        >
                            <button
                                v-for="l in [
                                    'curl',
                                    'javascript',
                                    'python',
                                ] as const"
                                :key="l"
                                type="button"
                                class="rounded-md px-2.5 py-1 text-xs font-medium transition-colors"
                                :class="
                                    language === l
                                        ? 'bg-white/15 text-white'
                                        : 'text-zinc-400 hover:text-white'
                                "
                                @click="language = l"
                            >
                                {{
                                    l === 'curl'
                                        ? 'cURL'
                                        : l === 'javascript'
                                          ? 'JavaScript'
                                          : 'Python'
                                }}
                            </button>
                            <button
                                type="button"
                                class="ml-auto rounded-md p-1.5 text-zinc-400 hover:text-white"
                                aria-label="Copy the example"
                                @click="copy(samples[language], 'sample')"
                            >
                                <Check
                                    v-if="copied === 'sample'"
                                    class="size-4 text-emerald-400"
                                /><Copy v-else class="size-4" />
                            </button>
                        </div>
                        <pre
                            class="overflow-x-auto p-4 text-xs leading-relaxed"
                            >{{ samples[language] }}</pre>
                    </div>

                    <ul class="mt-4 grid gap-2 text-xs text-muted-foreground">
                        <li>
                            <strong class="text-foreground"
                                >120 requests a minute</strong
                            >
                            for each key. Past that you get a 429; wait and try
                            again.
                        </li>
                        <li>
                            Lists come
                            <strong class="text-foreground">25 to a page</strong
                            >: add <code>?page=2</code> for the next.
                        </li>
                        <li>
                            A refused request returns a 4xx code with a
                            <code>message</code>; failed fields are under
                            <code>errors</code>.
                        </li>
                    </ul>
                </div>
            </section>
        </div>

        <!-- Reference -->
        <section
            class="animate-rise overflow-hidden surface"
            style="animation-delay: 120ms"
        >
            <div class="flex flex-wrap items-center gap-3 p-6 pb-4">
                <span
                    class="flex size-11 items-center justify-center rounded-2xl bg-gradient-to-br from-sky-500/25 to-sky-500/5 text-sky-600"
                    ><BookOpen class="size-5"
                /></span>
                <div>
                    <h2 class="font-semibold">What you can do</h2>
                    <p class="text-sm text-muted-foreground">
                        Every path starts with the base address above.
                    </p>
                </div>
                <a
                    href="/docs/api"
                    target="_blank"
                    rel="noopener"
                    class="ml-auto text-sm font-medium text-sky-600 hover:underline"
                    >Open the full reference →</a
                >
            </div>
            <div
                class="flex [scrollbar-width:none] gap-1 overflow-x-auto border-b px-6"
            >
                <button
                    v-for="g in reference"
                    :key="g.title"
                    type="button"
                    class="-mb-px border-b-2 px-3 py-2.5 text-sm font-medium whitespace-nowrap transition-colors"
                    :class="
                        group === g.title
                            ? 'border-primary text-foreground'
                            : 'border-transparent text-muted-foreground hover:text-foreground'
                    "
                    @click="group = g.title"
                >
                    {{ g.title }}
                </button>
            </div>
            <ul class="divide-y">
                <li
                    v-for="e in activeGroup"
                    :key="e.method + e.path"
                    class="grid gap-1.5 px-6 py-4 text-sm"
                >
                    <div class="flex flex-wrap items-center gap-2">
                        <span
                            class="w-16 rounded-md py-0.5 text-center text-xs font-semibold"
                            :class="tone[e.method]"
                            >{{ e.method }}</span
                        >
                        <code class="text-xs break-all">/{{ e.path }}</code>
                    </div>
                    <p class="text-muted-foreground">{{ e.summary }}</p>
                    <ul
                        v-if="e.fields.length"
                        class="flex flex-wrap gap-1.5 pt-0.5"
                    >
                        <li
                            v-for="f in e.fields"
                            :key="f"
                            class="rounded-full bg-muted px-2.5 py-1 text-xs text-muted-foreground"
                        >
                            {{ f }}
                        </li>
                    </ul>
                </li>
            </ul>
        </section>

        <!-- Create a key, then show it once -->
        <AppModal
            :open="createOpen"
            :title="shownKey ? 'Your new key' : 'Create an API key'"
            :description="
                shownKey
                    ? 'Copy it now. For your safety it is shown only this once.'
                    : 'Name it after what will use it, so you know which to remove later.'
            "
            @update:open="closeCreate"
        >
            <div v-if="shownKey" class="grid gap-4">
                <div
                    class="rounded-2xl border border-emerald-500/40 bg-emerald-500/10 p-4"
                    role="status"
                >
                    <code class="block text-sm break-all">{{ shownKey }}</code>
                    <Button
                        class="mt-3 w-full rounded-full"
                        @click="copy(shownKey, 'key')"
                    >
                        <Check v-if="copied === 'key'" /><Copy v-else />{{
                            copied === 'key' ? 'Copied' : 'Copy key'
                        }}
                    </Button>
                </div>
                <p
                    class="flex gap-2 rounded-xl bg-amber-500/10 p-3 text-xs text-amber-700 dark:text-amber-400"
                >
                    <ShieldAlert class="mt-0.5 size-4 shrink-0" />
                    Treat it like a password. Anyone with this key can use this
                    workspace through the API. If it leaks, remove it and make a
                    new one.
                </p>
            </div>
            <form
                v-else
                id="key-form"
                class="grid gap-4"
                @submit.prevent="make"
            >
                <div class="grid gap-1.5">
                    <Label for="key-name">Name</Label>
                    <Input
                        id="key-name"
                        v-model="form.name"
                        placeholder="My website"
                        maxlength="100"
                        autofocus
                    />
                    <p
                        v-if="form.errors.name"
                        role="alert"
                        class="text-sm text-destructive"
                    >
                        {{ form.errors.name }}
                    </p>
                </div>
                <fieldset class="grid gap-2">
                    <Label>What can it do?</Label>
                    <label
                        v-for="option in [
                            {
                                value: false,
                                title: 'Full access',
                                text: 'Read and change agents, contacts, campaigns and calls.',
                                icon: Zap,
                            },
                            {
                                value: true,
                                title: 'Read only',
                                text: 'Only fetch information. Good for reports and dashboards.',
                                icon: Eye,
                            },
                        ]"
                        :key="option.title"
                        class="flex cursor-pointer items-start gap-3 rounded-2xl border p-3 transition-colors has-[:checked]:border-primary has-[:checked]:bg-primary/5"
                    >
                        <input
                            v-model="form.read_only"
                            type="radio"
                            name="access"
                            :value="option.value"
                            class="sr-only"
                        />
                        <span
                            class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-muted"
                            ><component :is="option.icon" class="size-4"
                        /></span>
                        <span class="text-sm">
                            <span class="block font-medium">{{
                                option.title
                            }}</span>
                            <span class="text-muted-foreground">{{
                                option.text
                            }}</span>
                        </span>
                    </label>
                </fieldset>
            </form>
            <template #footer>
                <Button
                    v-if="shownKey"
                    class="rounded-full"
                    @click="closeCreate(false)"
                    >I have saved it</Button
                >
                <template v-else>
                    <Button variant="ghost" @click="closeCreate(false)"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="key-form"
                        class="rounded-full"
                        :disabled="form.processing || !form.name.trim()"
                        >Create key</Button
                    >
                </template>
            </template>
        </AppModal>

        <!-- Remove -->
        <AppModal
            :open="!!removing"
            title="Remove this key?"
            :description="
                removing
                    ? `Anything using “${removing.name}” stops working straight away. This cannot be undone.`
                    : ''
            "
            @update:open="(value: boolean) => value || (removing = null)"
        >
            <p class="text-sm text-muted-foreground">
                You can make a new key at any time.
            </p>
            <template #footer>
                <Button variant="ghost" @click="removing = null">Cancel</Button>
                <Button
                    variant="destructive"
                    class="rounded-full"
                    @click="confirmRemove"
                    ><Trash2 />Remove key</Button
                >
            </template>
        </AppModal>
    </div>
</template>
