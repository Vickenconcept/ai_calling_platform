<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import { FileSpreadsheet, Upload } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import AppModal from '@/components/calling/AppModal.vue';
import ListChoice, {
    defaultPick,
    listFields,
    pickReady,
} from '@/components/calling/ListChoice.vue';
import type { ListPick } from '@/components/calling/ListChoice.vue';
import { Button } from '@/components/ui/button';
import { useTeamUrl } from '@/composables/useTeamUrl';

const props = defineProps<{
    lists: { id: number; name: string }[];
    /** The list to start on, when opened from inside a list. */
    listId?: number | null;
}>();
const open = defineModel<boolean>('open', { required: true });
const { teamUrl } = useTeamUrl();
const page = usePage();

const dragging = ref(false);
const form = useForm<{ file: File | null }>({ file: null });
const pick = ref<ListPick>(defaultPick(props.lists, props.listId));
watch(open, (now) => {
    if (now) {
        pick.value = defaultPick(props.lists, props.listId);
    }
});

const listError = computed(
    () => (form.errors as Record<string, string | undefined>).list_id,
);
const importErrors = computed(() => page.props.flash?.import_errors ?? []);
const upload = () =>
    form
        .transform((data) => ({ ...data, ...listFields(pick.value) }))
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
</script>

<template>
    <AppModal
        v-model:open="open"
        title="Import contacts"
        description="Upload a CSV file with a header row. Everyone in it goes into the list you choose."
    >
        <ListChoice v-model="pick" :lists="lists" class="mb-4" />
        <p v-if="listError" class="mb-3 text-sm text-destructive">
            {{ listError }}
        </p>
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
                        ($event.target as HTMLInputElement).files?.[0] ?? null
                "
            />
        </label>
        <p class="mt-3 text-xs text-muted-foreground">
            Columns: phone (required), name, email, company, country, timezone,
            language, consent (yes/no), consent_source. Numbers starting with +
            work for any country. Local numbers are read using your workspace
            country.
        </p>
        <p v-if="form.errors.file" class="mt-2 text-sm text-destructive">
            {{ form.errors.file }}
        </p>
        <ul v-if="importErrors.length" class="mt-2 text-xs text-destructive">
            <li v-for="e in importErrors" :key="e">{{ e }}</li>
        </ul>
        <template #footer>
            <Button variant="ghost" @click="open = false">Close</Button>
            <Button
                class="rounded-full"
                :disabled="!form.file || !pickReady(pick) || form.processing"
                @click="upload"
                ><Upload />{{
                    form.processing ? 'Importing…' : 'Import'
                }}</Button
            >
        </template>
    </AppModal>
</template>
