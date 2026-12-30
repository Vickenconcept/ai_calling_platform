<script setup lang="ts">
import { Link, useForm, useHttp } from '@inertiajs/vue3';
import { Check } from '@lucide/vue';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import AppModal from '@/components/calling/AppModal.vue';
import type { Booking } from '@/components/calling/BookingHoursModal.vue';
import SelectField from '@/components/calling/SelectField.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTeamUrl } from '@/composables/useTeamUrl';

/** An earlier appointment to book the same person from. */
export type Again = {
    id: number;
    name: string;
    purpose: string;
    length: number | null;
};
type Person = { id: number; name: string | null; phone_e164: string };

const props = defineProps<{
    booking: Booking;
    /** The workspace's own calendar day. */
    today: string;
    again: Again | null;
}>();
const open = defineModel<boolean>('open', { required: true });
const { teamUrl } = useTeamUrl();

const services = [
    ...new Set([
        ...(props.again ? [props.again.purpose] : []),
        ...props.booking.services,
    ]),
].map((s) => ({ value: s, label: s }));
const lengths = [
    ...new Set([
        ...(props.again?.length ? [props.again.length] : []),
        ...props.booking.lengths,
    ]),
].sort((a, b) => a - b);

const form = useForm({
    contact_id: null as number | null,
    again: props.again?.id ?? null,
    service: services[0]?.value ?? '',
    length: props.again?.length ?? lengths[0] ?? 30,
    /** Empty until the server says which day is next to have room. */
    date: '',
    start: null as number | null,
});

const finding = ref('');
const people = ref<Person[] | null>(null);
const lookup = useHttp();
let timer: ReturnType<typeof setTimeout> | undefined;
const findPeople = async () => {
    try {
        people.value = (
            (await lookup.get(
                teamUrl(
                    `/calling/campaigns/people?q=${encodeURIComponent(finding.value)}`,
                ),
            )) as { data: Person[] }
        ).data;
    } catch {
        people.value = [];
    }
};
watch(finding, () => {
    clearTimeout(timer);
    timer = setTimeout(findPeople, 250);
});

type Day = { date: string; open: boolean; starts: number[] };
const times = ref<Day | null>(null);
const failed = ref(false);
const http = useHttp();
let asked = 0;
let shown = '';
const findTimes = async () => {
    const mine = ++asked;
    form.start = null;
    times.value = null;
    failed.value = false;

    try {
        const day = (await http.get(
            teamUrl(
                `/calling/appointments/free?date=${form.date}&length=${form.length}`,
            ),
        )) as Day;

        // A slower answer about a day no longer chosen is dropped.
        if (mine === asked) {
            shown = `${day.date} ${form.length}`;
            form.date = day.date;
            times.value = day;
        }
    } catch {
        failed.value = mine === asked;
    }
};
watch(
    () => `${form.date} ${form.length}`,
    (wanted) => wanted !== shown && findTimes(),
);
onMounted(() => {
    findTimes();

    if (!props.again) {
        findPeople();
    }
});
onBeforeUnmount(() => clearTimeout(timer));

const clock = (minutes: number) => {
    const h = Math.floor(minutes / 60);

    return `${h % 12 || 12}:${String(minutes % 60).padStart(2, '0')} ${h < 12 ? 'AM' : 'PM'}`;
};
const save = () =>
    form.post(teamUrl('/calling/appointments'), {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
        onError: async (errors) => {
            if (errors.start) {
                // Someone else took it: show what is left, and keep saying why.
                await findTimes();
                form.setError('start', errors.start);
            }
        },
    });
</script>

<template>
    <AppModal
        v-model:open="open"
        :title="again ? `Book ${again.name} again` : 'Book appointment'"
        description="Only times inside your opening hours that nobody has taken."
    >
        <form id="book-form" class="grid gap-5" @submit.prevent="save">
            <div v-if="!again" class="grid gap-2">
                <Label for="book-person">Who is it for?</Label>
                <Input
                    id="book-person"
                    v-model="finding"
                    type="search"
                    placeholder="Search name or number"
                />
                <ul
                    v-if="people?.length"
                    class="max-h-40 divide-y overflow-y-auto rounded-xl border text-sm"
                >
                    <li v-for="p in people" :key="p.id">
                        <button
                            type="button"
                            class="flex w-full items-center gap-2 px-3 py-2 text-left hover:bg-accent/40"
                            :class="form.contact_id === p.id && 'bg-primary/10'"
                            :aria-pressed="form.contact_id === p.id"
                            @click="form.contact_id = p.id"
                        >
                            <span class="min-w-0 flex-1 truncate">{{
                                p.name ?? p.phone_e164
                            }}</span>
                            <span
                                v-if="p.name"
                                class="text-muted-foreground tabular-nums"
                                >{{ p.phone_e164 }}</span
                            >
                            <Check
                                v-if="form.contact_id === p.id"
                                class="size-4 text-primary"
                            />
                        </button>
                    </li>
                </ul>
                <p v-else-if="people" class="text-sm text-muted-foreground">
                    Nobody found.
                    <Link
                        :href="teamUrl('/calling/contacts')"
                        class="text-primary hover:underline"
                        >Add them to your contacts</Link
                    >
                    first.
                </p>
            </div>
            <div class="grid gap-5 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label>What for</Label>
                    <SelectField v-model="form.service" :options="services" />
                </div>
                <div class="grid gap-2">
                    <Label for="book-date">Day</Label>
                    <Input
                        id="book-date"
                        v-model="form.date"
                        type="date"
                        :min="today"
                        required
                    />
                </div>
            </div>
            <div class="grid gap-2">
                <Label>How long</Label>
                <div class="flex flex-wrap gap-1.5">
                    <Button
                        v-for="n in lengths"
                        :key="n"
                        type="button"
                        size="sm"
                        class="rounded-full"
                        :variant="form.length === n ? 'default' : 'outline'"
                        :aria-pressed="form.length === n"
                        @click="form.length = n"
                        >{{ n }} min</Button
                    >
                </div>
            </div>
            <div class="grid gap-2" aria-live="polite">
                <Label>Time</Label>
                <div v-if="times?.starts.length" class="flex flex-wrap gap-1.5">
                    <Button
                        v-for="t in times.starts"
                        :key="t"
                        type="button"
                        size="sm"
                        class="rounded-full tabular-nums"
                        :variant="form.start === t ? 'default' : 'outline'"
                        :aria-pressed="form.start === t"
                        @click="form.start = t"
                        >{{ clock(t) }}</Button
                    >
                </div>
                <p v-else-if="times" class="text-sm text-muted-foreground">
                    {{
                        times.open
                            ? 'No free times left on this day. Try another.'
                            : 'You are closed on this day. Try another, or change your opening hours.'
                    }}
                </p>
                <p v-else-if="failed" class="text-sm text-destructive">
                    Could not load the times. Choose the day again.
                </p>
                <div v-else class="h-9 animate-pulse rounded-lg bg-muted" />
            </div>
            <p
                v-for="(message, field) in form.errors"
                :key="field"
                role="alert"
                class="text-sm text-destructive"
            >
                {{ message }}
            </p>
        </form>
        <template #footer>
            <Button variant="ghost" @click="open = false">Close</Button>
            <Button
                type="submit"
                form="book-form"
                :disabled="
                    form.processing ||
                    form.start === null ||
                    (!again && !form.contact_id)
                "
                >Book</Button
            >
        </template>
    </AppModal>
</template>
