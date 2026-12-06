<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Upload } from '@lucide/vue';
import { computed } from 'vue';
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

const form = useForm<{ file: File | null }>({ file: null });
const importErrors = computed(() => page.props.flash?.import_errors ?? []);
const upload = () =>
    form.post(teamUrl('/calling/contacts/import'), {
        forceFormData: true,
        preserveScroll: true,
    });
const search = (e: Event) =>
    router.get(
        teamUrl('/calling/contacts'),
        { q: (e.target as HTMLInputElement).value },
        { preserveState: true, replace: true },
    );
const dnc = (c: Contact) =>
    confirm(`Never call ${c.phone_e164} again?`) &&
    router.post(
        teamUrl(`/calling/contacts/${c.id}/do-not-call`),
        {},
        { preserveScroll: true },
    );
const consent = (c: Contact, status: 'granted' | 'revoked') =>
    router.post(
        teamUrl(`/calling/contacts/${c.id}/consent`),
        { status, source: 'dashboard' },
        { preserveScroll: true },
    );
</script>

<template>
    <Head title="Contacts" />
    <div class="flex flex-1 flex-col gap-6 p-4">
        <PageHeader
            title="Contacts"
            :description="`${props.contacts.total} contacts · ${suppressed} on the do-not-call list`"
        />

        <form
            class="flex flex-wrap items-center gap-3 rounded-xl border bg-card p-5"
            @submit.prevent="upload"
        >
            <input
                type="file"
                accept=".csv,text/csv"
                class="text-sm"
                @change="
                    form.file =
                        ($event.target as HTMLInputElement).files?.[0] ?? null
                "
            />
            <Button type="submit" :disabled="!form.file || form.processing"
                ><Upload />Import CSV</Button
            >
            <p class="w-full text-xs text-muted-foreground">
                Columns: phone (required), name, email, company, country,
                timezone, language, consent (yes/no), consent_source. Nigerian
                numbers like 0803 123 4567 are converted automatically.
            </p>
            <p v-if="form.errors.file" class="w-full text-sm text-destructive">
                {{ form.errors.file }}
            </p>
            <ul
                v-if="importErrors.length"
                class="w-full text-xs text-destructive"
            >
                <li v-for="e in importErrors" :key="e">{{ e }}</li>
            </ul>
        </form>

        <Input
            :model-value="filters.q ?? ''"
            placeholder="Search name or number"
            class="max-w-sm"
            @input="search"
        />

        <EmptyState
            v-if="!contacts.data.length"
            title="No contacts yet"
            description="Upload a CSV to add your first contacts."
        />
        <div v-else class="overflow-hidden rounded-xl border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left text-muted-foreground">
                    <tr>
                        <th class="p-3">Name</th>
                        <th class="p-3">Number</th>
                        <th class="p-3">Company</th>
                        <th class="p-3">Consent</th>
                        <th class="p-3" />
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="c in contacts.data" :key="c.id" class="border-t">
                        <td class="p-3 font-medium">{{ c.name ?? '—' }}</td>
                        <td class="p-3">{{ c.phone_e164 }}</td>
                        <td class="p-3">{{ c.company ?? '—' }}</td>
                        <td class="p-3">
                            <StatusBadge
                                :status="
                                    c.do_not_call
                                        ? 'do not call'
                                        : c.consent_status
                                "
                            />
                        </td>
                        <td class="p-3 text-right">
                            <Button
                                size="sm"
                                variant="ghost"
                                @click="consent(c, 'granted')"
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
        </div>
    </div>
</template>
