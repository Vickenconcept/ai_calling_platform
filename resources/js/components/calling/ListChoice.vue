<script lang="ts">
/** `pick` is 'none', 'new' or the id of an existing list. */
export type ListPick = { pick: string; new_list: string };

/** What the server expects for the chosen list. */
export const listFields = (c: ListPick) => ({
    list_id: c.pick !== 'none' && c.pick !== 'new' ? c.pick : null,
    new_list: c.pick === 'new' ? c.new_list.trim() : null,
});
</script>

<script setup lang="ts">
import { computed } from 'vue';
import SelectField from '@/components/calling/SelectField.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

const props = defineProps<{ lists: { id: number; name: string }[] }>();
const model = defineModel<ListPick>({ required: true });

const options = computed(() => [
    { value: 'none', label: 'No list' },
    ...props.lists.map((l) => ({ value: String(l.id), label: l.name })),
    { value: 'new', label: '+ A new list' },
]);
</script>

<template>
    <div class="grid gap-2">
        <Label>Put them in a list (optional)</Label>
        <SelectField v-model="model.pick" :options="options" />
        <Input
            v-if="model.pick === 'new'"
            v-model="model.new_list"
            placeholder="Name of the new list, like May leads"
        />
    </div>
</template>
