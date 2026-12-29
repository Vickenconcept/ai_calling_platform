<script lang="ts">
/** `pick` is 'new' or the id of an existing list. */
export type ListPick = { pick: string; new_list: string };

/** The list to start on: the one asked for, else the first, else a new one. */
export const defaultPick = (
    lists: { id: number }[],
    preferred?: number | null,
): ListPick => ({
    pick: preferred
        ? String(preferred)
        : lists.length
          ? String(lists[0].id)
          : 'new',
    new_list: '',
});

export const pickReady = (c: ListPick) =>
    c.pick !== 'new' || c.new_list.trim() !== '';

/** What the server expects for the chosen list. */
export const listFields = (c: ListPick) => ({
    list_id: c.pick !== 'new' ? c.pick : null,
    new_list: c.pick === 'new' ? c.new_list.trim() : null,
});
</script>

<script setup lang="ts">
import { computed } from 'vue';
import SearchSelect from '@/components/calling/SearchSelect.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

const props = defineProps<{
    lists: { id: number; name: string }[];
    label?: string;
}>();
const model = defineModel<ListPick>({ required: true });

const groups = computed(() => [
    { options: [{ value: 'new', label: '+ A new list' }] },
    {
        label: 'Your lists',
        options: props.lists.map((l) => ({
            value: String(l.id),
            label: l.name,
        })),
    },
]);
</script>

<template>
    <div class="grid gap-2">
        <Label>{{ label ?? 'Which list are they in?' }}</Label>
        <SearchSelect
            :model-value="model.pick"
            :groups="groups"
            placeholder="Choose a list"
            search-placeholder="Search your lists"
            @update:model-value="model.pick = $event"
        />
        <Input
            v-if="model.pick === 'new'"
            v-model="model.new_list"
            placeholder="Name of the new list, like May leads"
        />
    </div>
</template>
