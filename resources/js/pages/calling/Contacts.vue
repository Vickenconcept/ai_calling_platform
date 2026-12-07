<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { FileSpreadsheet, Search, Upload } from '@lucide/vue';
import { computed, ref } from 'vue';
import AppModal from '@/components/calling/AppModal.vue';
import EmptyState from '@/components/calling/EmptyState.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTeamUrl } from '@/composables/useTeamUrl';
import type { Contact, Paginated } from '@/types';

defineOptions({ layout: { breadcrumbs: [{ title: 'Contacts', href: '#' }] } });

const props = defineProps<{
    contacts: Paginated<Contact>;
    suppressed: number;
    filters: { q: string | null };
}>();
const { teamUrl } = useTeamUrl();
const page = usePage();
const open = ref(false);
const dragging = ref(false);

const form = useForm<{ file: File | null }>({ file: null });
const importErrors = computed(() => page.props.flash?.import_errors ?? []);
const upload = () =>
    form.post(teamUrl('/calling/contacts/import'), {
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
const search = (e: Event) =>
    router.get(
        teamUrl('/calling/contacts'),
        { q: (e.target as HTMLInputElement).value },
        { preserveState: true, replace: true },
    );
const goTo = (n: number) =>
    router.get(
        teamUrl('/calling/contacts'),
        { q: props.filters.q ?? '', page: n },
        { preserveState: true },
    );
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
            :description="`${props.contacts.total} contacts · ${suppressed} on the do-not-call list`"
        >
            <Button
                class="rounded-full shadow-lg shadow-primary/30"
                @click="open = true"
                ><Upload />Import CSV</Button
            >
        </PageHeader>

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
            title="No contacts yet"
            description="Upload a CSV to add your first contacts."
        >
            <Button class="rounded-full" @click="open = true"
                ><Upload />Import CSV</Button
            >
        </EmptyState>
        <div v-else class="animate-rise overflow-x-auto surface" style="--i: 1">
            <table class="w-full text-sm">
                <thead
                    class="bg-muted/50 text-left text-xs tracking-wide text-muted-foreground uppercase"
                >
                    <tr>
                        <th class="px-5 py-3">Name</th>
                        <th class="px-5 py-3">Number</th>
                        <th class="px-5 py-3">Company</th>
                        <th class="px-5 py-3">Consent</th>
                        <th class="px-5 py-3" />
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="c in contacts.data"
                        :key="c.id"
                        class="border-t transition-colors hover:bg-accent/50"
                    >
                        <td class="px-5 py-3 font-medium">
                            {{ c.name ?? '—' }}
                        </td>
                        <td class="px-5 py-3 tabular-nums">
                            {{ c.phone_e164 }}
                        </td>
                        <td class="px-5 py-3">{{ c.company ?? '—' }}</td>
                        <td class="px-5 py-3">
                            <StatusBadge
                                :status="
                                    c.do_not_call
                                        ? 'do not call'
                                        : c.consent_status
                                "
                            />
                        </td>
                        <td class="px-5 py-3 text-right whitespace-nowrap">
                            <Button
                                size="sm"
                                variant="ghost"
                                :disabled="c.do_not_call"
                                @click="consent(c)"
                                >Mark consent</Button
                            >
                            <Button
                                size="sm"
                                variant="ghost"
                                :disabled="c.do_not_call"
                                @click="dnc(c)"
                                >Do not call</Button
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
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
    </div>
</template>
