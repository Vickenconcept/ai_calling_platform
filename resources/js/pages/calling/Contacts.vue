<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    ChevronRight,
    FolderPlus,
    Folders,
    Search,
    Upload,
    UserPlus,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import AddContactModal from '@/components/calling/AddContactModal.vue';
import AppModal from '@/components/calling/AppModal.vue';
import ContactRow from '@/components/calling/ContactRow.vue';
import EmptyState from '@/components/calling/EmptyState.vue';
import ImportContactsModal from '@/components/calling/ImportContactsModal.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import SearchSelect from '@/components/calling/SearchSelect.vue';
import SimplePager from '@/components/calling/SimplePager.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTeamUrl } from '@/composables/useTeamUrl';
import type { Contact, Paginated } from '@/types';

defineOptions({ layout: { breadcrumbs: [{ title: 'Contacts', href: '#' }] } });

type ListRow = {
    id: number;
    name: string;
    contacts_count: number;
    created_at: string;
};
const props = defineProps<{
    view: 'lists' | 'people';
    lists: Paginated<ListRow> | null;
    contacts: Paginated<Contact> | null;
    listOptions: { id: number; name: string }[];
    listCount: number;
    everyone: number;
    suppressed: number;
    filters: { q: string | null };
}>();
const { teamUrl } = useTeamUrl();

const adding = ref(false);
const importing = ref(false);
const makingList = ref(false);

const show = (query: Record<string, string | number | null>) => {
    const params: Record<string, string | number | null> = {
        view: props.view,
        ...query,
    };

    router.get(
        teamUrl('/calling/contacts'),
        Object.fromEntries(
            Object.entries(params).filter(([, v]) => v !== null && v !== ''),
        ),
        { preserveState: true, replace: true },
    );
};
const search = (e: Event) => show({ q: (e.target as HTMLInputElement).value });
const goTo = (n: number) => show({ q: props.filters.q, page: n });

const listForm = useForm({ name: '' });
const createList = () =>
    listForm.post(teamUrl('/calling/lists'), {
        preserveScroll: true,
        onSuccess: () => {
            listForm.reset();
            makingList.value = false;
        },
    });

const selected = ref<number[]>([]);
const allTicked = computed(
    () =>
        !!props.contacts?.data.length &&
        props.contacts.data.every((c) => selected.value.includes(c.id)),
);
const toggle = (id: number) =>
    (selected.value = selected.value.includes(id)
        ? selected.value.filter((x) => x !== id)
        : [...selected.value, id]);
const toggleAll = () =>
    (selected.value = allTicked.value
        ? []
        : (props.contacts?.data.map((c) => c.id) ?? []));
const targetList = ref('');
const targetGroups = computed(() => [
    {
        options: props.listOptions.map((l) => ({
            value: String(l.id),
            label: l.name,
        })),
    },
]);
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
const added = (iso: string) =>
    new Date(iso).toLocaleDateString(undefined, {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
</script>

<template>
    <Head title="Contacts" />
    <div class="flex flex-1 flex-col gap-6 p-6">
        <PageHeader
            title="Contacts"
            :description="`${everyone} ${everyone === 1 ? 'person' : 'people'} in ${listCount} ${listCount === 1 ? 'list' : 'lists'} · ${suppressed} on the do-not-call list`"
        >
            <Button
                variant="outline"
                class="rounded-full"
                @click="makingList = true"
                ><FolderPlus />New list</Button
            >
            <Button
                variant="outline"
                class="rounded-full"
                @click="importing = true"
                ><Upload />Import CSV</Button
            >
            <Button
                class="rounded-full shadow-lg shadow-primary/30"
                @click="adding = true"
                ><UserPlus />Add contact</Button
            >
        </PageHeader>

        <EmptyState
            v-if="!everyone && !listCount"
            title="No contacts yet"
            description="Contacts live in lists, like “May leads”. Import a file into a new list, or add one person."
        >
            <Button class="rounded-full" @click="importing = true"
                ><Upload />Import CSV</Button
            >
            <Button
                variant="outline"
                class="rounded-full"
                @click="adding = true"
                ><UserPlus />Add contact</Button
            >
        </EmptyState>

        <template v-else>
            <div class="flex flex-wrap items-center gap-3">
                <nav
                    class="inline-flex gap-1 rounded-full border bg-card/70 p-1 shadow-sm"
                >
                    <Link
                        :href="teamUrl('/calling/contacts')"
                        class="rounded-full px-4 py-1.5 text-sm font-medium transition-all"
                        :class="
                            view === 'lists'
                                ? 'bg-primary text-primary-foreground shadow-md shadow-primary/30'
                                : 'text-muted-foreground hover:bg-accent hover:text-foreground'
                        "
                        >Lists · {{ listCount }}</Link
                    >
                    <Link
                        :href="teamUrl('/calling/contacts?view=people')"
                        class="rounded-full px-4 py-1.5 text-sm font-medium transition-all"
                        :class="
                            view === 'people'
                                ? 'bg-primary text-primary-foreground shadow-md shadow-primary/30'
                                : 'text-muted-foreground hover:bg-accent hover:text-foreground'
                        "
                        >Everyone · {{ everyone }}</Link
                    >
                </nav>
                <div class="relative max-w-sm min-w-56 flex-1">
                    <Search
                        class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        :model-value="filters.q ?? ''"
                        :placeholder="
                            view === 'lists'
                                ? 'Search your lists'
                                : 'Search name or number'
                        "
                        class="rounded-full bg-card pl-9"
                        @input="search"
                    />
                </div>
            </div>

            <div v-if="view === 'lists' && lists" class="animate-rise surface">
                <p
                    v-if="!lists.data.length"
                    class="p-8 text-center text-sm text-muted-foreground"
                >
                    No list matches that.
                </p>
                <ul v-else class="divide-y">
                    <li v-for="l in lists.data" :key="l.id">
                        <Link
                            :href="teamUrl(`/calling/lists/${l.id}`)"
                            class="flex items-center gap-3 px-4 py-3.5 transition-colors hover:bg-accent/40 sm:px-5"
                        >
                            <span
                                class="grid size-10 shrink-0 place-items-center rounded-xl bg-primary/10 text-primary"
                                ><Folders class="size-5"
                            /></span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-medium">{{
                                    l.name
                                }}</span>
                                <span
                                    class="block text-sm text-muted-foreground"
                                    >{{ l.contacts_count }}
                                    {{
                                        l.contacts_count === 1
                                            ? 'person'
                                            : 'people'
                                    }}
                                    · made {{ added(l.created_at) }}</span
                                >
                            </span>
                            <ChevronRight
                                class="size-5 shrink-0 text-muted-foreground"
                            />
                        </Link>
                    </li>
                </ul>
                <SimplePager
                    :page="lists.current_page"
                    :last-page="lists.last_page"
                    @go="goTo"
                />
            </div>

            <div
                v-else-if="view === 'people' && contacts"
                class="animate-rise surface"
            >
                <p
                    v-if="!contacts.data.length"
                    class="p-8 text-center text-sm text-muted-foreground"
                >
                    Nobody matches that.
                </p>
                <template v-else>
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
                            <span
                                v-if="!selected.length"
                                class="text-muted-foreground"
                                >Tick people to put them in another list</span
                            >
                            <span v-else class="font-medium"
                                >{{ selected.length }} selected</span
                            >
                        </label>
                        <template v-if="selected.length">
                            <div class="w-56">
                                <SearchSelect
                                    v-model="targetList"
                                    :groups="targetGroups"
                                    placeholder="Add to a list…"
                                    search-placeholder="Search your lists"
                                />
                            </div>
                            <Button
                                size="sm"
                                class="rounded-full"
                                :disabled="!targetList"
                                @click="addToList"
                                >Add</Button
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
                        <ContactRow
                            v-for="c in contacts.data"
                            :key="c.id"
                            :contact="c"
                            :selected="selected.includes(c.id)"
                            show-lists
                            @toggle="toggle(c.id)"
                        />
                    </ul>
                </template>
                <SimplePager
                    :page="contacts.current_page"
                    :last-page="contacts.last_page"
                    @go="goTo"
                />
            </div>
        </template>

        <AddContactModal v-model:open="adding" :lists="listOptions" />
        <ImportContactsModal v-model:open="importing" :lists="listOptions" />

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
                <Input
                    id="list-name"
                    v-model="listForm.name"
                    placeholder="e.g. May leads"
                    required
                />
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
    </div>
</template>
