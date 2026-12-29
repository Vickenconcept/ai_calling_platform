<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import AppModal from '@/components/calling/AppModal.vue';
import SelectField from '@/components/calling/SelectField.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

const props = defineProps<{
    carriers: { key: string; label: string; ready: boolean }[];
    workspaces: { id: number; name: string }[];
    /** The workspace that asked for this number, chosen already. */
    workspace?: string | null;
}>();
const open = defineModel<boolean>('open', { required: true });

const form = useForm({
    telephony_provider: props.carriers[0]?.key ?? '',
    e164: '',
    workspace: 'shared',
    max_concurrent: '',
});
watch(open, (isOpen) => {
    if (isOpen) {
        form.workspace = props.workspace ?? 'shared';
    }
});
const carrier = computed(() =>
    props.carriers.find((c) => c.key === form.telephony_provider),
);

const submit = () =>
    form
        .transform((data) => ({
            ...data,
            workspace: data.workspace === 'shared' ? null : data.workspace,
            max_concurrent: data.max_concurrent || null,
        }))
        .post('/admin/numbers/register', {
            preserveScroll: true,
            onSuccess: () => {
                open.value = false;
                form.reset();
            },
        });
</script>

<template>
    <AppModal
        v-model:open="open"
        title="Add a number you already have"
        description="For a carrier that does not sell numbers through its API, like Africa's Talking. Request the number in its dashboard first."
    >
        <form id="register-number" class="grid gap-4" @submit.prevent="submit">
            <div class="grid gap-2">
                <Label>Carrier</Label>
                <SelectField
                    v-model="form.telephony_provider"
                    :options="
                        carriers.map((c) => ({ value: c.key, label: c.label }))
                    "
                />
                <p
                    v-if="carrier && !carrier.ready"
                    class="text-sm text-amber-600"
                >
                    Add {{ carrier.label }}'s SIP details to the server settings
                    first.
                </p>
                <p
                    v-if="form.errors.telephony_provider"
                    class="text-sm text-destructive"
                >
                    {{ form.errors.telephony_provider }}
                </p>
            </div>
            <div class="grid gap-2">
                <Label for="register-e164">Number</Label>
                <Input
                    id="register-e164"
                    v-model="form.e164"
                    placeholder="+2347080629725"
                    autocomplete="off"
                />
                <p v-if="form.errors.e164" class="text-sm text-destructive">
                    {{ form.errors.e164 }}
                </p>
            </div>
            <div class="grid gap-2">
                <Label>Who uses it</Label>
                <SelectField
                    v-model="form.workspace"
                    :options="[
                        { value: 'shared', label: 'Everyone (shared number)' },
                        ...workspaces.map((w) => ({
                            value: String(w.id),
                            label: `Only ${w.name}`,
                        })),
                    ]"
                />
                <p class="text-sm text-muted-foreground">
                    A shared number takes turns between workspaces and hands
                    calls to another shared number when it is full. A number
                    kept for one workspace is theirs alone.
                </p>
            </div>
            <div class="grid gap-2">
                <Label for="register-limit"
                    >Most calls at once (optional)</Label
                >
                <Input
                    id="register-limit"
                    v-model="form.max_concurrent"
                    type="number"
                    min="1"
                    max="500"
                    placeholder="The carrier's usual limit"
                />
            </div>
        </form>
        <template #footer>
            <Button variant="outline" @click="open = false">Cancel</Button>
            <Button
                type="submit"
                form="register-number"
                :disabled="form.processing || !form.e164 || !carrier?.ready"
                >Add number</Button
            >
        </template>
    </AppModal>
</template>
