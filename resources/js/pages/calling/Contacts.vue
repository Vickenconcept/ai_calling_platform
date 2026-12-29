<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import {
    Ban,
    FileSpreadsheet,
    FolderPlus,
    Pencil,
    Search,
    ShieldCheck,
    Trash2,
    Upload,
    UserPlus,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import AppModal from '@/components/calling/AppModal.vue';
import EmptyState from '@/components/calling/EmptyState.vue';
import InitialsAvatar from '@/components/calling/InitialsAvatar.vue';
import ListChoice, { listFields } from '@/components/calling/ListChoice.vue';
import type { ListPick } from '@/components/calling/ListChoice.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTeamUrl } from '@/composables/useTeamUrl';
import type { Contact, Paginated } from '@/types';

defineOptions({ layout: { breadcrumbs: [{ title: 'Contacts', href: '#' }] } });

const props = defineProps<{
    contacts: Paginated<Contact>;
    lists: { id: number; name: string; contacts_count: number }[];
    everyone: number;
    suppressed: number;
    filters: { q: string | null; list: number | null };
}>();
const { teamUrl } = useTeamUrl();
const page = usePage();
const open = ref(false);
const adding = ref(false);
const person = useForm({ name: '', phone: '', consent: false });
const personList = ref<ListPick>({ pick: 'none', new_list: '' });
const startAdding = () => {
    personList.value = {
        pick: props.filters.list ? String(props.filters.list) : 'none',
        new_list: '',
    };
    adding.value = true;
};
const add = () =>
    person
        .transform((data) => ({ ...data, ...listFields(personList.value) }))
        .post(teamUrl('/calling/contacts'), {
            preserveScroll: true,
            onSuccess: () => {
                person.reset();
                adding.value = false;
            },
        });
const dragging = ref(false);

const form = useForm<{ file: File | null }>({ file: null });
const importList = ref<ListPick>({ pick: 'none', new_list: '' });
const startImport = () => {
    importList.value = {
        pick: props.filters.list ? String(props.filters.list) : 'none',
        new_list: '',
    };
    open.value = true;
};
const importErrors = computed(() => page.props.flash?.import_errors ?? []);
const upload = () =>
    form
        .transform((data) => ({ ...data, ...listFields(importList.value) }))
        .post(teamUrl('/calling/contacts/import'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset();

                if (!importErrors.value.length) {
                    open.value = false;
                }
            },
        });
const drop = (e: DragEvent) => {
    dragging.value = false;
    form.file = e.dataTransfer?.files?.[0] ?? null;
};
const show = (query: Record<string, string | number | null>) =>
    router.get(
        teamUrl('/calling/contacts'),
        Object.fromEntries(
            Object.entries(query).filter(([, v]) => v !== null && v !== ''),
        ),
        { preserveState: true, replace: true },
    );
const search = (e: Event) =>
    show({
        q: (e.target as HTMLInputElement).value,
        list: props.filters.list,
    });
const goTo = (n: number) =>
    show({ q: props.filters.q, list: props.filters.list, page: n });
const openList = (id: number | null) => {
    selected.value = [];
    show({ list: id });
};

const currentList = computed(
    () => props.lists.find((l) => l.id === props.filters.list) ?? null,
);
const makingList = ref(false);
const listForm = useForm({ name: '' });
const renaming = ref(false);
const createList = () =>
    listForm.post(teamUrl('/calling/lists'), {
        preserveScroll: true,
        onSuccess: () => {
            listForm.reset();
            makingList.value = false;
        },
    });
const startRename = () => {
    listForm.name = currentList.value?.name ?? '';
    renaming.value = true;
};
const renameList = () =>
    listForm.put(teamUrl(`/calling/lists/${props.filters.list}`), {
        preserveScroll: true,
        onSuccess: () => {
            listForm.reset();
            renaming.value = false;
        },
    });
const deleteList = () =>
    currentList.value &&
    confirm(
        `Delete the list "${currentList.value.name}"? The people stay in your contacts.`,
    ) &&
    router.delete(teamUrl(`/calling/lists/${currentList.value.id}`), {
        preserveScroll: true,
        onSuccess: () => openList(null),
    });

const selected = ref<number[]>([]);
const allTicked = computed(
    () =>
        props.contacts.data.length > 0 &&
        props.contacts.data.every((c) => selected.value.includes(c.id)),
);
const toggle = (id: number) =>
    (selected.value = selected.value.includes(id)
        ? selected.value.filter((x) => x !== id)
        : [...selected.value, id]);
const toggleAll = () =>
    (selected.value = allTicked.value
        ? []
        : props.contacts.data.map((c) => c.id));
const targetList = ref('');
const addToList = () =>
    targetList.value &&
    router.post(
        teamUrl(`/calling/lists/${targetList.value}/contacts`),
        { contact_ids: selected.value },
        {
            preserveScroll: true,
            onSuccess: () => {
                selected.value = [];
                targetList.value = '';
            },
        },
    );
const removeFromList = () =>
    router.delete(teamUrl(`/calling/lists/${props.filters.list}/contacts`), {
        data: { contact_ids: selected.value },
        preserveScroll: true,
        onSuccess: () => (selected.value = []),
    });
const dnc = (c: Contact) =>
    confirm(`Never call ${c.phone_e164} again?`) &&
    router.post(
        teamUrl(`/calling/contacts/${c.id}/do-not-call`),
        {},
        { preserveScroll: true },
    );
const consent = (c: Contact) =>
    router.post(
        teamUrl(`/calling/contacts/${c.id}/consent`),
        { status: 'granted', source: 'dashboard' },
        { preserveScroll: true },
    );
</script>

<template>
    <Head title="Contacts" />
    <div class="flex flex-1 flex-col gap-6 p-6">
        <PageHeader
            title="Contacts"
            :description="`${props.contacts.total} ${currentList ? `in ${currentList.name}` : 'contacts'} · ${suppressed} on the do-not-call list`"
        >
            <Button variant="outline" class="rounded-full" @click="startImport"
                ><Upload />Import CSV</Button
            >
            <Button
                class="rounded-full shadow-lg shadow-primary/30"
                @click="startAdding"
                ><UserPlus />Add contact</Button
            >
        </PageHeader>

        <div class="flex flex-wrap items-center gap-2">
            <button
                type="button"
                class="rounded-full border px-3.5 py-1.5 text-sm transition-colors"
                :class="
                    !filters.list
                        ? 'border-primary bg-primary text-primary-foreground'
                        : 'bg-card hover:bg-accent'
                "
                @click="openList(null)"
            >
                Everyone · {{ everyone }}
            </button>
            <button
                v-for="l in lists"
                :key="l.id"
                type="button"
                class="rounded-full border px-3.5 py-1.5 text-sm transition-colors"
                :class="
                    filters.list === l.id
                        ? 'border-primary bg-primary text-primary-foreground'
                        : 'bg-card hover:bg-accent'
                "
                @click="openList(l.id)"
            >
                {{ l.name }} · {{ l.contacts_count }}
            </button>
            <Button
                size="sm"
                variant="ghost"
                class="rounded-full"
                @click="makingList = true"
                ><FolderPlus />New list</Button
            >
            <template v-if="currentList">
                <Button
                    size="sm"
                    variant="ghost"
                    class="rounded-full text-muted-foreground"
                    @click="startRename"
                    ><Pencil />Rename</Button
                >
                <Button
                    size="sm"
                    variant="ghost"
                    class="rounded-full text-muted-foreground"
                    @click="deleteList"
                    ><Trash2 />Delete list</Button
                >
            </template>
        </div>

        <div class="relative max-w-sm">
            <Search
                class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
            />
            <Input
                :model-value="filters.q ?? ''"
                placeholder="Search name or number"
                class="rounded-full bg-card pl-9"
                @input="search"
            />
        </div>

        <EmptyState
            v-if="!contacts.data.length"
            :title="currentList ? 'This list is empty' : 'No contacts yet'"
            :description="
                currentList
                    ? 'Nobody is in this list yet. Import a file into it, or tick people under Everyone and add them here.'
                    : 'Add one person, or upload a whole list as a CSV file.'
            "
        >
            <Button class="rounded-full" @click="startAdding"
                ><UserPlus />Add contact</Button
            >
            <Button variant="outline" class="rounded-full" @click="startImport"
                ><Upload />Import CSV</Button
            >
        </EmptyState>
        <div v-else class="animate-rise surface" style="--i: 1">
            <div
                class="flex flex-wrap items-center gap-3 border-b px-4 py-2.5 text-sm sm:px-5"
            >
                <label class="flex items-center gap-2">
                    <input
                        type="checkbox"
                        class="size-4 accent-primary"
                        :checked="allTicked"
                        aria-label="Select everyone on this page"
                        @change="toggleAll"
                    />
                    <span v-if="!selected.length" class="text-muted-foreground"
                        >Tick people to put them in a list</span
                    >
                    <span v-else class="font-medium"
                        >{{ selected.length }} selected</span
                    >
                </label>
                <template v-if="selected.length">
                    <div class="flex items-center gap-2">
                        <select
                            v-model="targetList"
                            aria-label="List to add to"
                            class="h-8 rounded-full border bg-card px-3 text-sm"
                        >
                            <option value="" disabled>Add to a list…</option>
                            <option
                                v-for="l in lists"
                                :key="l.id"
                                :value="l.id"
                            >
                                {{ l.name }}
                            </option>
                        </select>
                        <Button
                            size="sm"
                            class="rounded-full"
                            :disabled="!targetList"
                            @click="addToList"
                            >Add</Button
                        >
                    </div>
                    <Button
                        v-if="currentList"
                        size="sm"
                        variant="outline"
                        class="rounded-full"
                        @click="removeFromList"
                        >Take out of this list</Button
                    >
                    <Button
                        size="sm"
                        variant="ghost"
                        class="rounded-full"
                        @click="selected = []"
                        >Clear</Button
                    >
                </template>
            </div>
            <ul class="divide-y">
                <li
                    v-for="c in contacts.data"
                    :key="c.id"
                    class="flex flex-wrap items-center gap-x-3 gap-y-2 px-4 py-3 transition-colors hover:bg-accent/40 sm:px-5"
                >
                    <input
                        type="checkbox"
                        class="size-4 accent-primary"
                        :checked="selected.includes(c.id)"
                        :aria-label="`Select ${c.name ?? c.phone_e164}`"
                        @change="toggle(c.id)"
                    />
                    <InitialsAvatar :name="c.name ?? c.phone_e164" />
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-medium">
                            {{ c.name ?? c.phone_e164 }}
                        </p>
                        <p
                            class="truncate text-sm text-muted-foreground tabular-nums"
                        >
                            {{ c.name ? c.phone_e164 : 'No name'
                            }}{{ c.company ? ` · ${c.company}` : '' }}
                        </p>
                        <StatusBadge
                            class="mt-1 sm:!hidden"
                            :status="
                                c.do_not_call ? 'do not call' : c.consent_status
                            "
                        />
                    </div>
                    <StatusBadge
                        class="!hidden sm:!inline-flex"
                        :status="
                            c.do_not_call ? 'do not call' : c.consent_status
                        "
                    />
                    <div
                        v-if="!c.do_not_call"
                        class="flex w-full gap-1 pl-13 sm:w-auto sm:pl-0"
                    >
                        <Button
                            v-if="c.consent_status !== 'granted'"
                            size="sm"
                            variant="outline"
                            class="rounded-full"
                            title="This person agreed to be called"
                            @click="consent(c)"
                            ><ShieldCheck />They agreed</Button
                        >
                        <Button
                            size="sm"
                            variant="ghost"
                            class="rounded-full text-muted-foreground"
                            @click="dnc(c)"
                            ><Ban />Do not call</Button
                        >
                    </div>
                </li>
            </ul>
            <div
                v-if="contacts.last_page > 1"
                class="flex items-center justify-end gap-2 border-t p-3 text-sm"
            >
                <Button
                    size="sm"
                    variant="outline"
                    :disabled="contacts.current_page <= 1"
                    @click="goTo(contacts.current_page - 1)"
                    >Previous</Button
                >
                <span class="text-muted-foreground"
                    >{{ contacts.current_page }} /
                    {{ contacts.last_page }}</span
                >
                <Button
                    size="sm"
                    variant="outline"
                    :disabled="contacts.current_page >= contacts.last_page"
                    @click="goTo(contacts.current_page + 1)"
                    >Next</Button
                >
            </div>
        </div>

        <AppModal
            v-model:open="adding"
            title="Add a contact"
            description="One person your agent can call."
        >
            <form id="person-form" class="grid gap-3" @submit.prevent="add">
                <ListChoice v-model="personList" :lists="lists" />
                <Label for="person-name">Name (optional)</Label>
                <Input id="person-name" v-model="person.name" />
                <Label for="person-phone">Phone number</Label>
                <Input
                    id="person-phone"
                    v-model="person.phone"
                    type="tel"
                    required
                />
                <p v-if="person.errors.phone" class="text-sm text-destructive">
                    {{ person.errors.phone }}
                </p>
                <label class="flex items-center gap-2 text-sm">
                    <input
                        v-model="person.consent"
                        type="checkbox"
                        class="size-4 accent-primary"
                    />
                    They agreed to be called
                </label>
            </form>
            <template #footer>
                <Button variant="ghost" @click="adding = false">Cancel</Button>
                <Button
                    type="submit"
                    form="person-form"
                    class="rounded-full"
                    :disabled="!person.phone || person.processing"
                    ><UserPlus />Add contact</Button
                >
            </template>
        </AppModal>

        <AppModal
            v-model:open="open"
            title="Import contacts"
            description="Upload a CSV file with a header row."
        >
            <label
                class="flex cursor-pointer flex-col items-center gap-2 rounded-2xl border-2 border-dashed p-8 text-center transition-all"
                :class="
                    dragging
                        ? 'scale-[1.01] border-primary bg-primary/10'
                        : 'hover:border-primary/50 hover:bg-accent/50'
                "
                @dragover.prevent="dragging = true"
                @dragleave="dragging = false"
                @drop.prevent="drop"
            >
                <FileSpreadsheet class="size-9 text-primary" />
                <span class="font-medium">{{
                    form.file?.name ?? 'Drop your CSV here or click to browse'
                }}</span>
                <input
                    type="file"
                    accept=".csv,text/csv"
                    class="sr-only"
                    @change="
                        form.file =
                            ($event.target as HTMLInputElement).files?.[0] ??
                            null
                    "
                />
            </label>
            <ListChoice v-model="importList" :lists="lists" class="mt-4" />
            <p class="mt-3 text-xs text-muted-foreground">
                Columns: phone (required), name, email, company, country,
                timezone, language, consent (yes/no), consent_source. Numbers
                starting with + work for any country. Local numbers are read
                using your workspace country.
            </p>
            <p v-if="form.errors.file" class="mt-2 text-sm text-destructive">
                {{ form.errors.file }}
            </p>
            <ul
                v-if="importErrors.length"
                class="mt-2 text-xs text-destructive"
            >
                <li v-for="e in importErrors" :key="e">{{ e }}</li>
            </ul>
            <template #footer>
                <Button variant="ghost" @click="open = false">Close</Button>
                <Button
                    class="rounded-full"
                    :disabled="!form.file || form.processing"
                    @click="upload"
                    ><Upload />{{
                        form.processing ? 'Importing…' : 'Import'
                    }}</Button
                >
            </template>
        </AppModal>

        <AppModal
            v-model:open="makingList"
            title="New list"
            description="A group of people, like “May leads”. Pick it when you make a campaign."
        >
            <form
                id="list-form"
                class="grid gap-3"
                @submit.prevent="createList"
            >
                <Label for="list-name">List name</Label>
                <Input id="list-name" v-model="listForm.name" required />
                <p v-if="listForm.errors.name" class="text-sm text-destructive">
                    {{ listForm.errors.name }}
                </p>
            </form>
            <template #footer>
                <Button variant="ghost" @click="makingList = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="list-form"
                    class="rounded-full"
                    :disabled="!listForm.name || listForm.processing"
                    ><FolderPlus />Create list</Button
                >
            </template>
        </AppModal>

        <AppModal v-model:open="renaming" title="Rename list">
            <form
                id="rename-form"
                class="grid gap-3"
                @submit.prevent="renameList"
            >
                <Label for="rename-name">List name</Label>
                <Input id="rename-name" v-model="listForm.name" required />
                <p v-if="listForm.errors.name" class="text-sm text-destructive">
                    {{ listForm.errors.name }}
                </p>
            </form>
            <template #footer>
                <Button variant="ghost" @click="renaming = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="rename-form"
                    class="rounded-full"
                    :disabled="!listForm.name || listForm.processing"
                    >Save</Button
                >
            </template>
        </AppModal>
    </div>
</template>
