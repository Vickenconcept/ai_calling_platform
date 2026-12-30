<script setup lang="ts">
import { Link, useHttp, usePage } from '@inertiajs/vue3';
import {
    History,
    Phone,
    PhoneCall,
    PhoneOff,
    RotateCcw,
    Volume2,
    VolumeX,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AgentAvatar from '@/components/calling/AgentAvatar.vue';
import AppModal from '@/components/calling/AppModal.vue';
import SelectField from '@/components/calling/SelectField.vue';
import Toggle from '@/components/calling/Toggle.vue';
import TranscriptChat from '@/components/calling/TranscriptChat.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCallSounds } from '@/composables/useCallSounds';
import { useTeamUrl } from '@/composables/useTeamUrl';

type TestCall = {
    id: number;
    status: string;
    outcome: string | null;
    to_number: string;
    duration_seconds: number | null;
    summary: string | null;
    transcript: string | null;
    error?: string | null;
};
type Running = TestCall & { agent_id: number; seconds: number };

const props = defineProps<{
    /** The window is open while this is set. */
    agent: { id: number; name: string; use_case?: string | null } | null;
    savedNumber: string | null;
    numbers: {
        id: number;
        /** Null for a shared number, which only the admin is told. */
        e164: string | null;
        label: string | null;
        shared?: boolean;
    }[];
    contacts: { id: number; name: string | null }[];
    /** Given where the agent is not already obvious. */
    agents?: { id: number; name: string; use_case?: string | null }[];
    numberId?: number | null;
}>();
const emit = defineEmits<{ close: [] }>();
const { teamUrl } = useTeamUrl();

/** A call cannot be ended in its first moments, so a slip of the finger cannot drop it. */
const HOLD_SECONDS = 10;

const agentId = ref('');
const lineId = ref('auto');
const page = usePage();
// The platform owner can pick the line. Everyone else just calls: the system chooses a number that
// can reach the person, unless they own several numbers themselves.
const canPickLine = computed(
    () =>
        props.numbers.length > 1 &&
        (!!page.props.auth.isAdmin || !props.numbers.some((n) => n.shared)),
);
const contactId = ref('none');
/** The one being heard, which may differ from the one the window was opened for. */
const speaker = computed(
    () =>
        props.agents?.find((a) => String(a.id) === agentId.value) ??
        props.agent,
);
const form = useHttp({
    test_number: '',
    confirm_test_number: false,
    phone_number_id: null as number | null,
    contact_id: null as number | null,
});
const sounds = useCallSounds();
const status = useHttp();
const hangUp = useHttp();
const quota = useHttp();
/** Test calls left this hour, and when the next one frees up once they are used. */
const allowance = ref<{ limit: number; left: number } | null>(null);
const freesAt = ref(0);
const tick = ref(Date.now());
let waitClock: ReturnType<typeof setInterval> | undefined;
const call = ref<TestCall | null>(null);
const callId = ref<number | null>(null);
const placedAt = ref(0);
const now = ref(Date.now());
let timer: ReturnType<typeof setTimeout> | undefined;
let clock: ReturnType<typeof setInterval> | undefined;

const done = computed(() => !!call.value?.outcome);
const failed = computed(() =>
    ['failed', 'cancelled'].includes(call.value?.status ?? ''),
);
/** Still ringing or talking: the window shows the call and the red button. */
const live = computed(() => !done.value && !failed.value);
const answered = computed(() => call.value?.status === 'in_progress');
const elapsed = computed(() =>
    Math.max(0, Math.floor((now.value - placedAt.value) / 1000)),
);
/** Seconds left before End call can be pressed. */
const wait = computed(() => Math.max(0, HOLD_SECONDS - elapsed.value));
const clockText = computed(
    () =>
        `${Math.floor(elapsed.value / 60)}:${String(elapsed.value % 60).padStart(2, '0')}`,
);

const progress = computed(() => {
    if (failed.value) {
        return call.value?.status === 'cancelled'
            ? 'The call was cancelled'
            : 'The call did not go through';
    }

    if (done.value) {
        return 'Call finished';
    }

    switch (call.value?.status) {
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
const outcomeNote = computed(
    () =>
        ({
            no_answer: 'Nobody picked up.',
            busy: 'The line was busy.',
            voicemail: 'It went to voicemail.',
            failed: 'It did not connect.',
        })[call.value?.outcome ?? ''] ?? null,
);

const freeIn = computed(() =>
    Math.max(0, Math.ceil((freesAt.value - tick.value) / 1000)),
);
const usedUp = computed(() => allowance.value?.left === 0);
const freeInText = computed(
    () =>
        `${Math.floor(freeIn.value / 60)}:${String(freeIn.value % 60).padStart(2, '0')}`,
);

async function loadAllowance() {
    clearInterval(waitClock);

    try {
        const next = (await quota.get(teamUrl('/calling/test-allowance'))) as {
            limit: number;
            left: number;
            retry_after: number;
            running: Running | null;
        };
        allowance.value = next;
        tick.value = Date.now();
        freesAt.value = tick.value + next.retry_after * 1000;

        if (next.retry_after > 0) {
            waitClock = setInterval(() => {
                tick.value = Date.now();

                if (tick.value >= freesAt.value) {
                    loadAllowance();
                }
            }, 1000);
        }

        return next.running;
    } catch {
        // The count is a help only; placing the call still checks the limit.
    }
}

/** Starts the clock and keeps asking how the call is going. */
function follow(id: number, seconds = 0) {
    callId.value = id;
    placedAt.value = Date.now() - seconds * 1000;
    now.value = Date.now();
    clock = setInterval(() => (now.value = Date.now()), 1000);
    poll(id);
}

/** The window was closed during a call: show that call again, not an empty form. */
async function open() {
    const running = await loadAllowance();

    // Not if it was closed meanwhile, or another call was just asked for.
    if (!running || !props.agent || callId.value || form.processing) {
        return;
    }

    agentId.value = String(running.agent_id);
    sounds.unlock();
    call.value = running;
    follow(running.id, running.seconds);
}

function stop() {
    sounds.stop();
    clearTimeout(timer);
    clearInterval(clock);
    clock = undefined;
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

    if (callId.value !== id) {
        return;
    }

    if (live.value) {
        timer = setTimeout(() => poll(id), 3000);
    } else {
        clearInterval(clock);
        clock = undefined;
    }
}

async function place() {
    // From this click, so the browser lets the ringing play.
    sounds.unlock();
    sounds.ring();
    form.clearErrors();

    form.phone_number_id =
        props.numberId ??
        (canPickLine.value && lineId.value !== 'auto'
            ? Number(lineId.value)
            : null);
    form.contact_id =
        contactId.value === 'none' ? null : Number(contactId.value);

    try {
        const { id } = (await form.post(
            teamUrl(`/calling/agents/${agentId.value}/test-call`),
        )) as { id: number };
        follow(id);
    } catch {
        // The reason is shown from form.errors.
        sounds.stop();
    }

    loadAllowance();
}

const end = () =>
    hangUp
        .post(teamUrl(`/calling/test-calls/${callId.value}/end`))
        .catch(() => {});

/** Back to the form, with the number kept, for another try. */
function again() {
    stop();
    form.clearErrors();
    hangUp.clearErrors();
}

/** Rings while it goes out, a rising note when picked up, a falling one when it ends or fails. */
watch(
    () => call.value?.status,
    (current, before) => {
        if (!current || current === before) {
            return;
        }

        if (current === 'in_progress') {
            sounds.connected();
        } else if (['queued', 'dialing'].includes(current)) {
            sounds.ring();
        } else if (before !== undefined || failed.value) {
            sounds.ended();
        }
    },
);

watch(
    () => props.agent,
    () => {
        stop();
        form.clearErrors();
        hangUp.clearErrors();
        form.test_number = props.savedNumber ?? '';
        form.confirm_test_number = false;
        agentId.value = String(props.agent?.id ?? '');
        lineId.value = 'auto';
        contactId.value = 'none';

        if (props.agent) {
            open();
        } else {
            clearInterval(waitClock);
        }
    },
    { immediate: true },
);
onBeforeUnmount(() => {
    stop();
    clearInterval(waitClock);
});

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
            <template v-if="canPickLine && !numberId">
                <Label>Calls from</Label>
                <SelectField
                    v-model="lineId"
                    :options="[
                        { value: 'auto', label: 'Pick the best number for me' },
                        ...numbers.map((n) => ({
                            value: String(n.id),
                            label: n.label
                                ? `${n.label} (${n.e164})`
                                : (n.e164 ?? ''),
                        })),
                    ]"
                />
            </template>
            <Label>Your phone number</Label>
            <Input
                v-model="form.test_number"
                type="tel"
                autocomplete="tel"
                placeholder="+1 415 555 0100"
            />
            <p class="-mt-1 text-xs text-muted-foreground">
                Start with + and the country code. Without it, the number is
                read as one from your own country.
            </p>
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
                v-for="(message, key) in usedUp ? {} : errors"
                :key="key"
                role="alert"
                class="text-sm text-destructive"
            >
                {{ message }}
            </p>
        </form>

        <div v-else class="grid gap-4" role="status">
            <div class="flex flex-col items-center gap-2 py-3 text-center">
                <span class="relative flex size-20 items-center justify-center">
                    <template v-if="live">
                        <span
                            class="absolute inset-0 animate-ping rounded-full opacity-40 motion-reduce:animate-none"
                            :class="answered ? 'bg-emerald-500' : 'bg-primary'"
                        />
                        <span
                            class="absolute inset-2 animate-ping rounded-full opacity-30 [animation-delay:400ms] motion-reduce:animate-none"
                            :class="answered ? 'bg-emerald-500' : 'bg-primary'"
                        />
                    </template>
                    <AgentAvatar
                        :template="speaker?.use_case"
                        class="relative size-16"
                        :class="failed && 'opacity-60 grayscale'"
                    />
                    <span
                        class="absolute right-0 bottom-0 flex size-7 items-center justify-center rounded-full text-white ring-4 ring-card"
                        :class="
                            failed
                                ? 'bg-destructive'
                                : answered
                                  ? 'bg-emerald-500'
                                  : done
                                    ? 'bg-muted-foreground'
                                    : 'bg-primary'
                        "
                    >
                        <PhoneOff v-if="failed" class="size-3.5" />
                        <PhoneCall v-else class="size-3.5" />
                    </span>
                </span>
                <p class="text-base font-semibold">{{ progress }}</p>
                <p class="text-sm text-muted-foreground tabular-nums">
                    {{ call?.to_number }}
                    <template v-if="live"> · {{ clockText }}</template>
                    <template v-else-if="call?.duration_seconds">
                        · {{ call.duration_seconds }}s</template
                    >
                </p>
                <p v-if="outcomeNote" class="text-sm">{{ outcomeNote }}</p>
                <!-- Only the platform owner sees which carrier or service refused the call. -->
                <p
                    v-if="page.props.auth.isAdmin && call?.error"
                    class="mt-2 rounded-xl bg-red-500/10 px-3 py-2 text-left text-xs text-red-700 dark:text-red-300"
                >
                    {{ call.error }}
                </p>
            </div>

            <div
                v-if="call?.summary"
                class="rounded-2xl border border-primary/15 bg-primary/5 p-4"
            >
                <p class="text-xs font-semibold text-primary">Summary</p>
                <p class="mt-1 text-sm leading-relaxed">{{ call.summary }}</p>
            </div>
            <TranscriptChat
                v-if="call?.transcript"
                class="max-h-72"
                :transcript="call.transcript"
                :agent-name="speaker?.name ?? 'Agent'"
                :template="speaker?.use_case"
                person-name="You"
                :live="live"
            />
            <p v-if="errors.call" role="alert" class="text-sm text-destructive">
                {{ errors.call }}
            </p>

            <button
                v-if="live"
                type="button"
                class="mx-auto flex items-center gap-1.5 text-xs text-muted-foreground transition-colors hover:text-foreground"
                :aria-pressed="sounds.muted.value"
                @click="sounds.toggleMuted"
            >
                <VolumeX v-if="sounds.muted.value" class="size-3.5" />
                <Volume2 v-else class="size-3.5" />
                {{
                    sounds.muted.value
                        ? 'Ringing is off'
                        : 'Ringing sound and vibration are on'
                }}
            </button>

            <div v-if="live" class="grid gap-2">
                <Button
                    variant="destructive"
                    size="lg"
                    class="w-full rounded-full tabular-nums"
                    :disabled="hangUp.processing || wait > 0 || !answered"
                    @click="end"
                    ><PhoneOff />{{
                        hangUp.processing
                            ? 'Ending…'
                            : wait > 0
                              ? `End call in ${wait}s`
                              : 'End call'
                    }}</Button
                >
                <p class="text-center text-xs text-muted-foreground">
                    {{
                        answered
                            ? 'You can end the call once the timer is done.'
                            : 'Works once you answer. To stop it now, decline on your phone.'
                    }}
                </p>
            </div>
        </div>

        <div
            v-if="allowance && (!callId || !live)"
            class="mt-4 rounded-2xl p-3"
            :class="usedUp ? 'bg-amber-500/10' : 'bg-muted/60'"
        >
            <div class="flex items-center justify-between gap-3 text-sm">
                <span class="font-medium">{{
                    usedUp
                        ? 'All test calls used'
                        : `${allowance.left} of ${allowance.limit} test calls left this hour`
                }}</span>
                <span
                    v-if="usedUp"
                    class="font-semibold text-amber-700 tabular-nums dark:text-amber-300"
                    >{{ freeInText }}</span
                >
            </div>
            <div class="mt-2 flex gap-1" aria-hidden="true">
                <span
                    v-for="n in allowance.limit"
                    :key="n"
                    class="h-1.5 flex-1 rounded-full"
                    :class="n <= allowance.left ? 'bg-primary' : 'bg-border'"
                />
            </div>
            <p v-if="usedUp" class="mt-2 text-xs text-muted-foreground">
                You can place the next one when the countdown ends.
            </p>
        </div>

        <template #footer>
            <Button variant="ghost" @click="emit('close')">Close</Button>
            <template v-if="callId && !live">
                <Button as-child variant="outline" class="rounded-full">
                    <Link :href="teamUrl('/calling/calls')"
                        ><History />Call history</Link
                    >
                </Button>
                <Button class="rounded-full" :disabled="usedUp" @click="again"
                    ><RotateCcw />Call again</Button
                >
            </template>
            <Button
                v-else-if="!callId"
                type="submit"
                form="test-call-form"
                class="rounded-full"
                :disabled="
                    form.processing ||
                    !form.test_number ||
                    !form.confirm_test_number ||
                    usedUp
                "
                ><Phone />Call me now</Button
            >
        </template>
    </AppModal>
</template>
