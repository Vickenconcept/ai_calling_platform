<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Pencil,
    Search,
    Trash2,
    Upload,
    UserPlus,
    Users,
} from '@lucide/vue';
import { ref } from 'vue';
import AddContactModal from '@/components/calling/AddContactModal.vue';
import AddPeopleToListModal from '@/components/calling/AddPeopleToListModal.vue';
import AppModal from '@/components/calling/AppModal.vue';
import ContactRow from '@/components/calling/ContactRow.vue';
import EmptyState from '@/components/calling/EmptyState.vue';
import ImportContactsModal from '@/components/calling/ImportContactsModal.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import SimplePager from '@/components/calling/SimplePager.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTeamUrl } from '@/composables/useTeamUrl';
import type { Contact, Paginated } from '@/types';

defineOptions({ layout: { breadcrumbs: [{ title: 'Contacts', href: '#' }] } });

const props = defineProps<{
    list: { id: number; name: string; is_default: boolean };
    contacts: Paginated<Contact>;
    listOptions: { id: number; name: string }[];
    filters: { q: string | null };
}>();
const { teamUrl } = useTeamUrl();

const adding = ref(false);
const importing = ref(false);
const addingPeople = ref(false);
const renaming = ref(false);

const show = (query: Record<string, string | number | null>) =>
    router.get(
        teamUrl(`/calling/lists/${props.list.id}`),
        Object.fromEntries(
            Object.entries(query).filter(([, v]) => v !== null && v !== ''),
        ),
        { preserveState: true, replace: true },
    );
const search = (e: Event) => show({ q: (e.target as HTMLInputElement).value });
const goTo = (n: number) => show({ q: props.filters.q, page: n });

const renameForm = useForm({ name: props.list.name });
const startRename = () => {
    renameForm.name = props.list.name;
    renaming.value = true;
};
const rename = () =>
    renameForm.put(teamUrl(`/calling/lists/${props.list.id}`), {
        preserveScroll: true,
        onSuccess: () => (renaming.value = false),
    });
const remove = () =>
    confirm(
        `Delete the list "${props.list.name}"? People who are only in it move to Unsorted. Nobody is deleted.`,
    ) && router.delete(teamUrl(`/calling/lists/${props.list.id}`));
</script>

<template>
    <Head :title="list.name" />
    <div class="flex flex-1 flex-col gap-6 p-6">
        <Link
            :href="teamUrl('/calling/contacts')"
            class="inline-flex w-fit items-center gap-1.5 text-sm text-muted-foreground transition-colors hover:text-foreground"
            ><ArrowLeft class="size-4" />All lists</Link
        >
        <PageHeader
            :title="list.name"
            :description="`${contacts.total} ${contacts.total === 1 ? 'person' : 'people'} in this list`"
        >
            <Button
                variant="outline"
                class="rounded-full"
                @click="addingPeople = true"
                ><Users />Add people</Button
            >
            <Button
                variant="outline"
                class="rounded-full"
                @click="importing = true"
                ><Upload />Import CSV</Button
            >
            <Button class="rounded-full shadow-xs" @click="adding = true"
                ><UserPlus />Add contact</Button
            >
        </PageHeader>

        <div class="flex flex-wrap items-center gap-3">
            <div class="relative max-w-sm min-w-56 flex-1">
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
            <template v-if="!list.is_default">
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
                    @click="remove"
                    ><Trash2 />Delete list</Button
                >
            </template>
        </div>

        <EmptyState
            v-if="!contacts.data.length"
            :title="filters.q ? 'Nobody matches that' : 'This list is empty'"
            :description="
                filters.q
                    ? 'Try another name or number.'
                    : 'Add people already in your contacts, import a file, or add one person.'
            "
        >
            <Button class="rounded-full" @click="addingPeople = true"
                ><Users />Add people</Button
            >
            <Button
                variant="outline"
                class="rounded-full"
                @click="importing = true"
                ><Upload />Import CSV</Button
            >
        </EmptyState>
        <div v-else class="animate-rise surface">
            <ul class="divide-y">
                <ContactRow
                    v-for="c in contacts.data"
                    :key="c.id"
                    :contact="c"
                    show-lists
                />
            </ul>
            <SimplePager
                :page="contacts.current_page"
                :last-page="contacts.last_page"
                @go="goTo"
            />
        </div>

        <AddContactModal
            v-model:open="adding"
            :lists="listOptions"
            :list-id="list.id"
        />
        <ImportContactsModal
            v-model:open="importing"
            :lists="listOptions"
            :list-id="list.id"
        />
        <AddPeopleToListModal
            v-model:open="addingPeople"
            :list-id="list.id"
            :list-name="list.name"
        />

        <AppModal v-model:open="renaming" title="Rename list">
            <form id="rename-form" class="grid gap-3" @submit.prevent="rename">
                <Label for="rename-name">List name</Label>
                <Input
                    id="rename-name"
                    v-model="renameForm.name"
                    placeholder="e.g. May leads"
                    required
                />
                <p
                    v-if="renameForm.errors.name"
                    class="text-sm text-destructive"
                >
                    {{ renameForm.errors.name }}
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
                    :disabled="!renameForm.name || renameForm.processing"
                    >Save</Button
                >
            </template>
        </AppModal>
    </div>
</template>
