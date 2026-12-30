<script setup lang="ts">
import { Link, useForm, useHttp } from '@inertiajs/vue3';
import {
    CalendarCheck,
    ChevronLeft,
    ChevronRight,
    Moon,
    Sun,
    Sunrise,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import AppModal from '@/components/calling/AppModal.vue';
import type { Booking } from '@/components/calling/BookingHoursModal.vue';
import InitialsAvatar from '@/components/calling/InitialsAvatar.vue';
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
    date: '',
    start: null as number | null,
});

const finding = ref('');
const person = ref<Person | null>(null);
const pickPerson = (p: Person | null) => {
    person.value = p;
    form.contact_id = p?.id ?? null;
};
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
/** One week at a time. The server picks the first: it starts on the next day with room. */
const week = ref<Day[] | null>(null);
const failed = ref(false);
const http = useHttp();
let asked = 0;
const findTimes = async (from = '') => {
    const mine = ++asked;
    form.start = null;
    week.value = null;
    failed.value = false;

    try {
        const { days } = (await http.get(
            teamUrl(
                `/calling/appointments/free?length=${form.length}${from ? `&from=${from}` : ''}`,
            ),
        )) as { days: Day[] };

        // A slower answer about a week no longer shown is dropped.
        if (mine === asked) {
            week.value = days;
            form.date = (
                days.find((d) => d.date === form.date && d.starts.length) ??
                days.find((d) => d.starts.length) ??
                days[0]
            ).date;
        }
    } catch {
        failed.value = mine === asked;
    }
};
const chosen = computed(
    () => week.value?.find((d) => d.date === form.date) ?? null,
);
const parts = computed(() =>
    [
        { label: 'Morning', icon: Sunrise, from: 0, to: 720 },
        { label: 'Afternoon', icon: Sun, from: 720, to: 1020 },
        { label: 'Evening', icon: Moon, from: 1020, to: 1440 },
    ]
        .map((p) => ({
            ...p,
            starts: (chosen.value?.starts ?? []).filter(
                (t) => t >= p.from && t < p.to,
            ),
        }))
        .filter((p) => p.starts.length),
);
const shift = (days: number) => {
    const first = new Date(week.value![0].date);
    first.setUTCDate(first.getUTCDate() + days);
    const from = first.toISOString().slice(0, 10);
    findTimes(from < props.today ? props.today : from);
};
const pickDay = (date: string) => {
    form.date = date;
    form.start = null;
};
const pickLength = (n: number) => {
    form.length = n;
    findTimes(week.value?.[0].date ?? '');
};
onMounted(() => {
    findTimes();

    if (!props.again) {
        findPeople();
    }
});
onBeforeUnmount(() => clearTimeout(timer));

// These are calendar days of the workspace, so they are read as UTC and never shifted.
const written = (date: string, options: Intl.DateTimeFormatOptions) =>
    new Date(date).toLocaleDateString('en', { ...options, timeZone: 'UTC' });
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
                await findTimes(week.value?.[0].date ?? '');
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
                <div
                    v-if="person"
                    class="flex items-center gap-3 rounded-xl border border-primary/40 bg-primary/5 px-3 py-2 text-sm"
                >
                    <InitialsAvatar
                        :name="person.name ?? person.phone_e164"
                        class="!size-8 text-xs"
                    />
                    <span class="min-w-0 flex-1">
                        <span class="block truncate font-medium">{{
                            person.name ?? person.phone_e164
                        }}</span>
                        <span
                            v-if="person.name"
                            class="block text-muted-foreground tabular-nums"
                            >{{ person.phone_e164 }}</span
                        >
                    </span>
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        class="rounded-full"
                        @click="pickPerson(null)"
                        >Change</Button
                    >
                </div>
                <Input
                    v-else
                    id="book-person"
                    v-model="finding"
                    type="search"
                    placeholder="Search name or number"
                />
                <ul
                    v-if="!person && people?.length"
                    class="max-h-40 divide-y overflow-y-auto rounded-xl border text-sm"
                >
                    <li v-for="p in people" :key="p.id">
                        <button
                            type="button"
                            class="flex w-full items-center gap-2 px-3 py-2 text-left hover:bg-accent/40"
                            @click="pickPerson(p)"
                        >
                            <InitialsAvatar
                                :name="p.name ?? p.phone_e164"
                                class="!size-7 text-[10px]"
                            />
                            <span class="min-w-0 flex-1 truncate">{{
                                p.name ?? p.phone_e164
                            }}</span>
                            <span
                                v-if="p.name"
                                class="text-muted-foreground tabular-nums"
                                >{{ p.phone_e164 }}</span
                            >
                        </button>
                    </li>
                </ul>
                <p
                    v-else-if="!person && people"
                    class="text-sm text-muted-foreground"
                >
                    Nobody found.
                    <Link
                        :href="teamUrl('/calling/contacts')"
                        class="text-primary hover:underline"
                        >Add them to your contacts</Link
                    >
                    first.
                </p>
            </div>
            <div class="grid gap-5 sm:grid-cols-[1fr_auto]">
                <div class="grid content-start gap-2">
                    <Label>What for</Label>
                    <SelectField v-model="form.service" :options="services" />
                </div>
                <div class="grid content-start gap-2">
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
                            @click="pickLength(n)"
                            >{{ n }} min</Button
                        >
                    </div>
                </div>
            </div>
            <div class="grid gap-2" aria-live="polite">
                <div class="flex items-center gap-1">
                    <Label class="mr-auto">Day</Label>
                    <template v-if="week">
                        <span class="text-sm text-muted-foreground">{{
                            written(form.date, {
                                month: 'long',
                                year: 'numeric',
                            })
                        }}</span>
                        <Button
                            type="button"
                            size="icon-sm"
                            variant="ghost"
                            aria-label="Earlier days"
                            :disabled="week[0].date <= today"
                            @click="shift(-7)"
                            ><ChevronLeft
                        /></Button>
                        <Button
                            type="button"
                            size="icon-sm"
                            variant="ghost"
                            aria-label="Later days"
                            @click="shift(7)"
                            ><ChevronRight
                        /></Button>
                    </template>
                </div>
                <div v-if="week" class="grid grid-cols-7 gap-1.5">
                    <button
                        v-for="d in week"
                        :key="d.date"
                        type="button"
                        class="grid justify-items-center gap-0.5 rounded-xl border py-2 text-xs transition-colors disabled:border-transparent disabled:bg-muted/50 disabled:text-muted-foreground/60"
                        :class="
                            form.date === d.date && d.starts.length
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'enabled:hover:border-primary/50 enabled:hover:bg-primary/5'
                        "
                        :disabled="!d.starts.length"
                        :aria-pressed="form.date === d.date"
                        :title="
                            d.starts.length
                                ? `${d.starts.length} free times`
                                : d.open
                                  ? 'No free times'
                                  : 'Closed'
                        "
                        @click="pickDay(d.date)"
                    >
                        {{ written(d.date, { weekday: 'short' }) }}
                        <span class="text-base font-semibold tabular-nums">{{
                            Number(d.date.slice(8))
                        }}</span>
                    </button>
                </div>
                <div
                    v-else-if="!failed"
                    class="h-16 animate-pulse rounded-xl bg-muted"
                />
                <p v-else class="text-sm text-destructive">
                    Could not load the times.
                    <button
                        type="button"
                        class="font-medium underline"
                        @click="findTimes()"
                    >
                        Try again
                    </button>
                </p>
            </div>
            <div v-if="week" class="grid gap-3" aria-live="polite">
                <p v-if="!parts.length" class="text-sm text-muted-foreground">
                    Nothing free in these days. Look at later ones, or change
                    your opening hours.
                </p>
                <div v-for="p in parts" :key="p.label" class="grid gap-2">
                    <p
                        class="flex items-center gap-1.5 text-sm text-muted-foreground"
                    >
                        <component :is="p.icon" class="size-4" />{{ p.label }}
                    </p>
                    <div class="grid grid-cols-3 gap-1.5 sm:grid-cols-4">
                        <Button
                            v-for="t in p.starts"
                            :key="t"
                            type="button"
                            size="sm"
                            class="rounded-lg tabular-nums"
                            :variant="form.start === t ? 'default' : 'outline'"
                            :aria-pressed="form.start === t"
                            @click="form.start = t"
                            >{{ clock(t) }}</Button
                        >
                    </div>
                </div>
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
            <p
                v-if="form.start !== null"
                class="mr-auto self-center text-sm font-medium"
            >
                {{
                    written(form.date, {
                        weekday: 'short',
                        day: 'numeric',
                        month: 'short',
                    })
                }}, {{ clock(form.start) }}
            </p>
            <Button variant="ghost" @click="open = false">Close</Button>
            <Button
                type="submit"
                form="book-form"
                class="rounded-full"
                :disabled="
                    form.processing ||
                    form.start === null ||
                    (!again && !form.contact_id)
                "
                ><CalendarCheck />Book</Button
            >
        </template>
    </AppModal>
</template>
