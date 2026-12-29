<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { UserPlus } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import AppModal from '@/components/calling/AppModal.vue';
import ListChoice, {
    defaultPick,
    listFields,
    pickReady,
} from '@/components/calling/ListChoice.vue';
import type { ListPick } from '@/components/calling/ListChoice.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTeamUrl } from '@/composables/useTeamUrl';

const props = defineProps<{
    lists: { id: number; name: string }[];
    /** The list to start on, when opened from inside a list. */
    listId?: number | null;
}>();
const open = defineModel<boolean>('open', { required: true });
const { teamUrl } = useTeamUrl();

const person = useForm({ name: '', phone: '', consent: false });
const pick = ref<ListPick>(defaultPick(props.lists, props.listId));
watch(open, (now) => {
    if (now) {
        pick.value = defaultPick(props.lists, props.listId);
    }
});

const listError = computed(
    () => (person.errors as Record<string, string | undefined>).list_id,
);
const add = () =>
    person
        .transform((data) => ({ ...data, ...listFields(pick.value) }))
        .post(teamUrl('/calling/contacts'), {
            preserveScroll: true,
            onSuccess: () => {
                person.reset();
                open.value = false;
            },
        });
</script>

<template>
    <AppModal
        v-model:open="open"
        title="Add a contact"
        description="One person your agent can call. Every contact lives in a list."
    >
        <form id="person-form" class="grid gap-3" @submit.prevent="add">
            <ListChoice v-model="pick" :lists="lists" />
            <p v-if="listError" class="text-sm text-destructive">
                {{ listError }}
            </p>
            <Label for="person-name">Name (optional)</Label>
            <Input id="person-name" v-model="person.name"
 placeholder="e.g. Ngozi Eze" />
            <Label for="person-phone">Phone number</Label>
            <Input
                id="person-phone"
                v-model="person.phone"
 placeholder="e.g. 0803 123 4567 or +234 803 123 4567"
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
            <Button variant="ghost" @click="open = false">Cancel</Button>
            <Button
                type="submit"
                form="person-form"
                class="rounded-full"
                :disabled="
                    !person.phone || !pickReady(pick) || person.processing
                "
                ><UserPlus />Add contact</Button
            >
        </template>
    </AppModal>
</template>
