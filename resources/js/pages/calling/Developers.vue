<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Check, Copy, KeyRound, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import EmptyState from '@/components/calling/EmptyState.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import SectionTabs from '@/components/calling/SectionTabs.vue';
import Toggle from '@/components/calling/Toggle.vue';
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

const props = defineProps<{
    keys: {
        id: number;
        name: string;
        hint: string | null;
        read_only: boolean;
        last_used_at: string | null;
        created_at: string;
    }[];
    baseUrl: string;
    workspace: string;
    canManage: boolean;
    reference: { title: string; endpoints: Endpoint[] }[];
}>();
const { teamUrl } = useTeamUrl();
const { setupTabs } = useCallingNav();
const page = usePage();

const form = useForm({ name: '', read_only: false });
const newKey = computed(() => page.props.flash?.api_key as string | undefined);
const copied = ref('');

const root = computed(() => `${props.baseUrl}/workspaces/${props.workspace}`);
const example = computed(
    () =>
        `curl ${root.value}/agents \\\n  -H "Authorization: Bearer ${newKey.value ?? 'YOUR_API_KEY'}"`,
);

const make = () =>
    form.post(teamUrl('/calling/developers/keys'), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
const remove = (id: number, name: string) => {
    if (
        confirm(
            `Remove "${name}"? Anything using this key stops working straight away.`,
        )
    ) {
        router.delete(teamUrl(`/calling/developers/keys/${id}`), {
            preserveScroll: true,
        });
    }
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

const used = (value: string | null) =>
    value ? new Date(value).toLocaleDateString() : 'Never';
const tone: Record<string, string> = {
    GET: 'bg-emerald-500/15 text-emerald-600',
    POST: 'bg-sky-500/15 text-sky-600',
    PUT: 'bg-amber-500/15 text-amber-600',
    DELETE: 'bg-rose-500/15 text-rose-600',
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

        <section class="animate-rise surface p-6">
            <h2 class="font-semibold">Start here</h2>
            <p class="mt-1 text-sm text-muted-foreground">
                Make a key below, then send it with every request. Everything is
                JSON, and a key only reaches this workspace.
            </p>
            <div class="mt-4 grid gap-3 text-sm">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="w-24 text-muted-foreground">Address</span>
                    <code class="rounded-lg bg-muted px-2 py-1 break-all">{{
                        root
                    }}</code>
                    <Button
                        variant="ghost"
                        size="sm"
                        class="rounded-full"
                        @click="copy(root, 'root')"
                    >
                        <Check v-if="copied === 'root'" /><Copy v-else />
                    </Button>
                </div>
                <div class="flex items-start gap-2">
                    <span class="w-24 shrink-0 pt-1 text-muted-foreground"
                        >Try it</span
                    >
                    <pre
                        class="min-w-0 flex-1 overflow-x-auto rounded-xl bg-muted p-3 text-xs"
                        >{{ example }}</pre>
                    <Button
                        variant="ghost"
                        size="sm"
                        class="rounded-full"
                        @click="copy(example, 'example')"
                    >
                        <Check v-if="copied === 'example'" /><Copy v-else />
                    </Button>
                </div>
            </div>
            <ul
                class="mt-4 grid gap-1 text-xs text-muted-foreground sm:grid-cols-2"
            >
                <li>
                    Lists come 25 to a page. Add <code>?page=2</code> for the
                    next.
                </li>
                <li>
                    Each key may make 120 requests a minute. Past that you get a
                    429; wait and try again.
                </li>
                <li>
                    A read-only key can fetch but not change anything (403
                    otherwise).
                </li>
                <li>
                    A refused request returns a 4xx code and a
                    <code>message</code>; fields that failed are under
                    <code>errors</code>.
                </li>
            </ul>
        </section>

        <section class="animate-rise surface p-6">
            <div class="flex flex-wrap items-center gap-3">
                <span
                    class="flex size-10 items-center justify-center rounded-2xl bg-primary/15 text-primary"
                    ><KeyRound class="size-5"
                /></span>
                <div class="flex-1">
                    <h2 class="font-semibold">API keys</h2>
                    <p class="text-sm text-muted-foreground">
                        Treat a key like a password. Anyone who has it can use
                        this workspace through the API.
                    </p>
                </div>
            </div>

            <div
                v-if="newKey"
                class="mt-4 rounded-2xl border border-emerald-500/40 bg-emerald-500/10 p-4"
                role="status"
            >
                <p class="text-sm font-medium">
                    Copy your new key now. It is shown only this once.
                </p>
                <div class="mt-2 flex items-center gap-2">
                    <code
                        class="min-w-0 flex-1 rounded-lg bg-background/70 px-3 py-2 text-xs break-all"
                        >{{ newKey }}</code
                    >
                    <Button class="rounded-full" @click="copy(newKey, 'key')">
                        <Check v-if="copied === 'key'" /><Copy v-else />{{
                            copied === 'key' ? 'Copied' : 'Copy'
                        }}
                    </Button>
                </div>
            </div>

            <form
                v-if="canManage"
                class="mt-4 flex flex-wrap items-end gap-3"
                @submit.prevent="make"
            >
                <div class="grid min-w-52 flex-1 gap-1.5">
                    <Label for="key-name">What is it for?</Label>
                    <Input
                        id="key-name"
                        v-model="form.name"
                        placeholder="My website"
                        maxlength="100"
                    />
                </div>
                <label class="flex items-center gap-2 pb-2 text-sm">
                    <Toggle v-model="form.read_only" /> Read only
                </label>
                <Button
                    type="submit"
                    class="rounded-full"
                    :disabled="form.processing || !form.name.trim()"
                    >Make a key</Button
                >
            </form>
            <p
                v-if="form.errors.name"
                role="alert"
                class="mt-2 text-sm text-destructive"
            >
                {{ form.errors.name }}
            </p>
            <p v-if="!canManage" class="mt-4 text-sm text-muted-foreground">
                Only the owner or an admin of this workspace can make keys.
            </p>

            <EmptyState
                v-if="!keys.length"
                class="mt-4"
                title="No keys yet"
                description="Make one to start using the API."
            />
            <ul v-else class="mt-4 divide-y rounded-2xl border">
                <li
                    v-for="key in keys"
                    :key="key.id"
                    class="flex flex-wrap items-center gap-3 p-3 text-sm"
                >
                    <div class="min-w-0 flex-1">
                        <div class="font-medium">
                            {{ key.name }}
                            <span
                                v-if="key.read_only"
                                class="ml-1 rounded-full bg-muted px-2 py-0.5 text-xs font-normal text-muted-foreground"
                                >Read only</span
                            >
                        </div>
                        <div class="text-xs text-muted-foreground">
                            acp_…{{ key.hint }} · Last used
                            {{ used(key.last_used_at) }}
                        </div>
                    </div>
                    <Button
                        v-if="canManage"
                        variant="ghost"
                        size="sm"
                        class="rounded-full text-destructive"
                        :aria-label="`Remove ${key.name}`"
                        @click="remove(key.id, key.name)"
                        ><Trash2 /> Remove</Button
                    >
                </li>
            </ul>
        </section>

        <section class="animate-rise surface p-6">
            <h2 class="font-semibold">What you can do</h2>
            <p class="mt-1 text-sm text-muted-foreground">
                Every address below starts with
                <code class="break-all">{{ root }}</code>.
            </p>
            <div class="mt-4 grid gap-3">
                <details
                    v-for="group in reference"
                    :key="group.title"
                    class="rounded-2xl border"
                >
                    <summary
                        class="cursor-pointer p-3 text-sm font-medium select-none"
                    >
                        {{ group.title }}
                        <span class="text-xs font-normal text-muted-foreground"
                            >· {{ group.endpoints.length }}</span
                        >
                    </summary>
                    <ul class="divide-y border-t">
                        <li
                            v-for="e in group.endpoints"
                            :key="e.method + e.path"
                            class="grid gap-1 p-3 text-sm"
                        >
                            <div class="flex flex-wrap items-center gap-2">
                                <span
                                    class="rounded-md px-2 py-0.5 text-xs font-semibold"
                                    :class="tone[e.method]"
                                    >{{ e.method }}</span
                                >
                                <code class="text-xs break-all"
                                    >/{{ e.path }}</code
                                >
                            </div>
                            <p class="text-muted-foreground">{{ e.summary }}</p>
                            <ul
                                v-if="e.fields.length"
                                class="ml-4 list-disc text-xs text-muted-foreground"
                            >
                                <li v-for="f in e.fields" :key="f">{{ f }}</li>
                            </ul>
                        </li>
                    </ul>
                </details>
            </div>
        </section>
    </div>
</template>
