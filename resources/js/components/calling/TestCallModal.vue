<script setup lang="ts">
import { useHttp } from '@inertiajs/vue3';
import { Phone, PhoneOff } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AppModal from '@/components/calling/AppModal.vue';
import SelectField from '@/components/calling/SelectField.vue';
import Toggle from '@/components/calling/Toggle.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTeamUrl } from '@/composables/useTeamUrl';

type TestCall = {
    id: number;
    status: string;
    outcome: string | null;
    to_number: string;
    duration_seconds: number | null;
    summary: string | null;
    transcript: string | null;
};

const props = defineProps<{
    /** The window is open while this is set. */
    agent: { id: number; name: string } | null;
    savedNumber: string | null;
    numbers: { id: number; e164: string; label: string | null }[];
    contacts: { id: number; name: string | null }[];
    /** Given where the agent is not already obvious. */
    agents?: { id: number; name: string }[];
    numberId?: number | null;
}>();
const emit = defineEmits<{ close: [] }>();
const { teamUrl } = useTeamUrl();

const agentId = ref('');
const lineId = ref('');
const contactId = ref('none');
const form = useHttp({
    test_number: '',
    confirm_test_number: false,
    phone_number_id: null as number | null,
    contact_id: null as number | null,
});
const status = useHttp();
const hangUp = useHttp();
const call = ref<TestCall | null>(null);
const callId = ref<number | null>(null);
let timer: ReturnType<typeof setTimeout> | undefined;

const done = computed(() => !!call.value?.outcome);
const progress = computed(() => {
    if (done.value) {
        return call.value?.status === 'failed'
            ? 'The call did not go through'
            : 'Call finished';
    }

    switch (call.value?.status) {
        case 'cancelled':
            return 'The call was cancelled';
        case 'in_progress':
            return 'On the call…';
        case 'completed':
            return 'Call ended. Writing the summary…';
        case 'dialing':
            return 'Ringing your phone…';
        default:
            return 'Placing the call…';
    }
});

function stop() {
    clearTimeout(timer);
    callId.value = null;
    call.value = null;
}

async function poll(id: number) {
    try {
        const next = (await status.get(
            teamUrl(`/calling/test-calls/${id}`),
        )) as TestCall;

        if (callId.value !== id) {
            return;
        }

        call.value = next;
    } catch {
        // Asked again below.
    }

    if (callId.value === id && !done.value) {
        timer = setTimeout(() => poll(id), 3000);
    }
}

async function place() {
    form.clearErrors();

    form.phone_number_id = lineId.value ? Number(lineId.value) : null;
    form.contact_id =
        contactId.value === 'none' ? null : Number(contactId.value);

    try {
        const { id } = (await form.post(
            teamUrl(`/calling/agents/${agentId.value}/test-call`),
        )) as { id: number };
        callId.value = id;
        poll(id);
    } catch {
        // The reason is shown from form.errors.
    }
}

const end = () =>
    hangUp
        .post(teamUrl(`/calling/test-calls/${callId.value}/end`))
        .catch(() => {});

watch(
    () => props.agent,
    () => {
        stop();
        form.clearErrors();
        hangUp.clearErrors();
        form.test_number = props.savedNumber ?? '';
        form.confirm_test_number = false;
        agentId.value = String(props.agent?.id ?? '');
        lineId.value = String(props.numberId ?? props.numbers[0]?.id ?? '');
        contactId.value = 'none';
    },
);
onBeforeUnmount(stop);

const errors = computed(() => ({
    ...(form.errors as Record<string, string>),
    ...(hangUp.errors as Record<string, string>),
}));
</script>

<template>
    <AppModal
        :open="!!agent"
        title="Test call"
        description="Hear the agent on your own phone."
        @update:open="(value: boolean) => value || emit('close')"
    >
        <form
            v-if="!callId"
            id="test-call-form"
            class="grid gap-3"
            @submit.prevent="place"
        >
            <template v-if="(agents?.length ?? 0) > 1">
                <Label>Agent</Label>
                <SelectField
                    v-model="agentId"
                    :options="
                        agents!.map((a) => ({
                            value: String(a.id),
                            label: a.name,
                        }))
                    "
                />
            </template>
            <template v-if="numbers.length > 1">
                <Label>Calls from</Label>
                <SelectField
                    v-model="lineId"
                    :options="
                        numbers.map((n) => ({
                            value: String(n.id),
                            label: n.label ? `${n.label} (${n.e164})` : n.e164,
                        }))
                    "
                />
            </template>
            <Label>Your phone number</Label>
            <Input
                v-model="form.test_number"
                type="tel"
                autocomplete="tel"
                placeholder="+1 415 555 0100"
            />
            <label class="flex items-center gap-2 text-sm">
                <Toggle v-model="form.confirm_test_number" />
                This is my own phone
            </label>
            <template v-if="contacts.length">
                <Label>Practise on a contact</Label>
                <SelectField
                    v-model="contactId"
                    :options="[
                        { value: 'none', label: 'Nobody in particular' },
                        ...contacts.map((c) => ({
                            value: String(c.id),
                            label: c.name ?? `Contact ${c.id}`,
                        })),
                    ]"
                />
                <p class="text-xs text-muted-foreground">
                    The agent talks to you as if you were them. They are not
                    called or changed.
                </p>
            </template>
            <p
                v-for="(message, key) in errors"
                :key="key"
                role="alert"
                class="text-sm text-destructive"
            >
                {{ message }}
            </p>
        </form>
        <div v-else class="grid gap-3 text-center" role="status">
            <p class="text-base font-semibold">{{ progress }}</p>
            <p class="text-sm text-muted-foreground">
                {{ call?.to_number }}
                <template v-if="call?.duration_seconds">
                    · {{ call.duration_seconds }}s</template
                >
                <template v-if="call?.outcome">
                    · {{ call.outcome.replace(/_/g, ' ') }}</template
                >
            </p>
            <p v-if="call?.summary" class="text-sm">{{ call.summary }}</p>
            <p
                v-if="call?.transcript"
                class="max-h-48 overflow-y-auto text-left text-sm whitespace-pre-wrap"
            >
                {{ call.transcript }}
            </p>
            <p v-if="errors.call" role="alert" class="text-sm text-destructive">
                {{ errors.call }}
            </p>
        </div>
        <template #footer>
            <Button variant="ghost" @click="emit('close')">Close</Button>
            <Button
                v-if="!callId"
                type="submit"
                form="test-call-form"
                class="rounded-full"
                :disabled="
                    form.processing ||
                    !form.test_number ||
                    !form.confirm_test_number
                "
                ><Phone />Call me now</Button
            >
            <Button
                v-else-if="call?.status === 'in_progress'"
                variant="destructive"
                class="rounded-full"
                :disabled="hangUp.processing"
                @click="end"
                ><PhoneOff />End call</Button
            >
        </template>
    </AppModal>
</template>
