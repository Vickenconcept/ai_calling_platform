<script setup lang="ts">
import { router, useHttp } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import { ref, watch } from 'vue';
import AppModal from '@/components/calling/AppModal.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTeamUrl } from '@/composables/useTeamUrl';

const props = defineProps<{ listId: number; listName: string }>();
const open = defineModel<boolean>('open', { required: true });
const { teamUrl } = useTeamUrl();

type Person = { id: number; name: string | null; phone_e164: string };
const people = ref<Person[]>([]);
const picked = ref<number[]>([]);
const finding = ref('');
const http = useHttp();
let timer: ReturnType<typeof setTimeout> | undefined;

async function load() {
    try {
        const res = (await http.get(
            teamUrl(
                `/calling/lists/${props.listId}/candidates?q=${encodeURIComponent(finding.value)}`,
            ),
        )) as { data: Person[] };
        people.value = res.data;
    } catch {
        people.value = [];
    }
}

watch(open, (now) => {
    if (now) {
        picked.value = [];
        finding.value = '';
        load();
    }
});
watch(finding, () => {
    clearTimeout(timer);
    timer = setTimeout(load, 250);
});

const toggle = (id: number) =>
    (picked.value = picked.value.includes(id)
        ? picked.value.filter((x) => x !== id)
        : [...picked.value, id]);
const add = () =>
    router.post(
        teamUrl(`/calling/lists/${props.listId}/contacts`),
        { contact_ids: picked.value },
        { preserveScroll: true, onSuccess: () => (open.value = false) },
    );
</script>

<template>
    <AppModal
        v-model:open="open"
        :title="`Add people to ${listName}`"
        description="Tick people who are already in your contacts."
    >
        <div class="relative">
            <Search
                class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
            />
            <Input
                v-model="finding"
                type="search"
                placeholder="Search name or number"
                class="pl-9"
            />
        </div>
        <p
            v-if="!people.length"
            class="py-8 text-center text-sm text-muted-foreground"
        >
            Nobody else to add. Use Add contact or Import CSV for new people.
        </p>
        <ul v-else class="mt-3 max-h-72 divide-y overflow-y-auto text-sm">
            <li v-for="p in people" :key="p.id">
                <label class="flex items-center gap-3 py-2">
                    <input
                        type="checkbox"
                        class="size-4 accent-primary"
                        :checked="picked.includes(p.id)"
                        @change="toggle(p.id)"
                    />
                    <span class="min-w-0 flex-1 truncate">{{
                        p.name ?? p.phone_e164
                    }}</span>
                    <span
                        v-if="p.name"
                        class="text-muted-foreground tabular-nums"
                        >{{ p.phone_e164 }}</span
                    >
                </label>
            </li>
        </ul>
        <template #footer>
            <Button variant="ghost" @click="open = false">Cancel</Button>
            <Button class="rounded-full" :disabled="!picked.length" @click="add"
                >Add {{ picked.length || '' }}</Button
            >
        </template>
    </AppModal>
</template>
