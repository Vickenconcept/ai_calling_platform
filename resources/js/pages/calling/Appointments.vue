<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    CalendarDays,
    Check,
    Clock,
    Pencil,
    Phone,
    Plus,
    UserX,
    X,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import BookAppointmentModal from '@/components/calling/BookAppointmentModal.vue';
import type { Again } from '@/components/calling/BookAppointmentModal.vue';
import BookingHoursModal from '@/components/calling/BookingHoursModal.vue';
import type { Booking } from '@/components/calling/BookingHoursModal.vue';
import EmptyState from '@/components/calling/EmptyState.vue';
import InitialsAvatar from '@/components/calling/InitialsAvatar.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTeamUrl } from '@/composables/useTeamUrl';

type Appointment = {
    id: number;
    call_id: number | null;
    name: string | null;
    phone: string | null;
    purpose: string;
    status: 'booked' | 'done' | 'missed' | 'cancelled';
    is_test: boolean;
    date: string;
    time: string | null;
    length: number | null;
    started: boolean;
    asked: string | null;
};

defineOptions({
    layout: { breadcrumbs: [{ title: 'Appointments', href: '#' }] },
});
const props = defineProps<{
    upcoming: Appointment[];
    earlier: Appointment[];
    today: string;
    booking: Booking;
    reading: boolean;
}>();
const hoursOpen = ref(false);
const bookOpen = ref(false);
const again = ref<Again | null>(null);
const book = (a?: Appointment) => {
    again.value = a
        ? {
              id: a.id,
              name: a.name ?? a.phone ?? 'Name not given',
              purpose: a.purpose,
              length: a.length,
          }
        : null;
    bookOpen.value = true;
};
const { teamUrl } = useTeamUrl();

// Dates arrive as the workspace's own calendar days, so they are read as UTC and never shifted.
const day = (date: string) => {
    const gap =
        (Date.parse(date) - Date.parse(props.today)) / (24 * 60 * 60 * 1000);
    const written = new Date(date).toLocaleDateString(undefined, {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        timeZone: 'UTC',
    });

    return gap === 0 ? 'Today' : gap === 1 ? 'Tomorrow' : written;
};
const clock = (time: string | null) => {
    if (!time) {
        return 'No time said';
    }

    const [h, m] = time.split(':').map(Number);

    return `${h % 12 || 12}:${String(m).padStart(2, '0')} ${h < 12 ? 'AM' : 'PM'}`;
};
const days = computed(() => {
    const groups: { date: string; items: Appointment[] }[] = [];

    for (const a of props.upcoming) {
        if (groups.at(-1)?.date !== a.date) {
            groups.push({ date: a.date, items: [] });
        }

        groups.at(-1)!.items.push(a);
    }

    return groups;
});

const mark = (a: Appointment, status: Appointment['status']) =>
    router.put(
        teamUrl(`/calling/appointments/${a.id}`),
        { status },
        { preserveScroll: true },
    );
const editing = ref<number | null>(null);
const form = useForm({ date: '', time: '' });
const edit = (a: Appointment) => {
    editing.value = a.id;
    form.date = a.date;
    form.time = a.time ?? '';
    form.clearErrors();
};
// The caller asked for another time that was already taken, so a person decides.
const move = (a: Appointment) => {
    const [date, time] = a.asked!.split(' ');
    router.put(
        teamUrl(`/calling/appointments/${a.id}`),
        { date, time },
        { preserveScroll: true },
    );
};
const save = () =>
    form
        .transform((data) => ({ date: data.date, time: data.time || null }))
        .put(teamUrl(`/calling/appointments/${editing.value}`), {
            preserveScroll: true,
            onSuccess: () => (editing.value = null),
        });
</script>

<template>
    <Head title="Appointments" />
    <div class="flex flex-1 flex-col gap-6 p-4 sm:p-6">
        <PageHeader
            title="Appointments"
            description="Days your agents agreed on calls, and any you book yourself."
        >
            <Button variant="outline" @click="hoursOpen = true"
                ><Clock class="size-4" /> Opening hours</Button
            >
            <Button @click="book()"
                ><Plus class="size-4" /> Book appointment</Button
            >
        </PageHeader>
        <BookingHoursModal
            v-if="hoursOpen"
            v-model:open="hoursOpen"
            :booking="booking"
        />
        <BookAppointmentModal
            v-if="bookOpen"
            v-model:open="bookOpen"
            :booking="booking"
            :today="today"
            :again="again"
        />
        <p v-if="!reading" class="surface p-4 text-sm">
            Calls are not being read, so new appointments are not picked up. See
            <Link
                :href="teamUrl('/calling/integrations')"
                class="text-primary underline"
                >Setup &amp; billing</Link
            >.
        </p>
        <EmptyState
            v-if="!upcoming.length"
            title="Nothing coming up"
            description="When someone agrees a day on a call, it appears here. You can also book one yourself."
        />

        <section v-for="group in days" :key="group.date" class="grid gap-3">
            <h2 class="flex items-center gap-2 font-semibold">
                <CalendarDays class="size-4 text-primary" />
                {{ day(group.date) }}
            </h2>
            <article
                v-for="a in group.items"
                :key="a.id"
                class="animate-rise surface p-4"
            >
                <div class="flex flex-wrap items-center gap-3">
                    <span
                        class="w-24 shrink-0 text-sm font-bold tabular-nums"
                        :class="{ 'text-muted-foreground': !a.time }"
                        >{{ clock(a.time)
                        }}<span
                            v-if="a.length"
                            class="block text-xs font-normal text-muted-foreground"
                            >{{ a.length }} min</span
                        ></span
                    >
                    <InitialsAvatar :name="a.name ?? a.phone ?? '?'" />
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-semibold">
                            {{ a.name ?? 'Name not given' }}
                            <span
                                v-if="a.is_test"
                                class="ml-1 rounded-full bg-muted px-2 text-xs font-normal"
                                >Test</span
                            >
                        </p>
                        <p class="text-sm text-muted-foreground">
                            {{ a.purpose }}
                        </p>
                        <p
                            v-if="a.phone"
                            class="flex items-center gap-1 text-xs text-muted-foreground"
                        >
                            <Phone class="size-3" /> {{ a.phone }}
                        </p>
                        <p v-if="a.asked" class="mt-1 text-sm">
                            Asked to move to
                            {{ day(a.asked.slice(0, 10)) }},
                            {{ clock(a.asked.slice(11)) }}
                            <button
                                type="button"
                                class="ml-1 text-primary hover:underline"
                                @click="move(a)"
                            >
                                Move it
                            </button>
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <Link
                            v-if="a.call_id"
                            :href="teamUrl(`/calling/calls/${a.call_id}`)"
                            class="text-sm text-primary hover:underline"
                            >Open call</Link
                        >
                        <Button size="sm" variant="outline" @click="edit(a)"
                            ><Pencil class="size-3.5" /> Change</Button
                        >
                        <Button
                            size="sm"
                            variant="outline"
                            @click="mark(a, 'done')"
                            ><Check class="size-3.5" /> Done</Button
                        >
                        <Button
                            v-if="a.started"
                            size="sm"
                            variant="outline"
                            title="They did not come"
                            @click="mark(a, 'missed')"
                            ><UserX class="size-3.5" /> Missed</Button
                        >
                        <Button
                            size="sm"
                            variant="ghost"
                            @click="mark(a, 'cancelled')"
                            ><X class="size-3.5" /> Cancel</Button
                        >
                    </div>
                </div>
                <form
                    v-if="editing === a.id"
                    class="mt-3 flex flex-wrap items-center gap-2 border-t pt-3"
                    @submit.prevent="save"
                >
                    <Input
                        v-model="form.date"
                        type="date"
                        required
                        aria-label="Date"
                        class="w-auto"
                    />
                    <Input
                        v-model="form.time"
                        type="time"
                        aria-label="Time"
                        class="w-auto"
                    />
                    <Button type="submit" size="sm" :disabled="form.processing"
                        >Save</Button
                    >
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        @click="editing = null"
                        >Close</Button
                    >
                    <p
                        v-if="form.errors.date || form.errors.time"
                        role="alert"
                        class="w-full text-sm text-destructive"
                    >
                        {{ form.errors.date ?? form.errors.time }}
                    </p>
                </form>
            </article>
        </section>

        <details v-if="earlier.length" class="surface p-4">
            <summary class="cursor-pointer font-semibold">
                Past and cancelled ({{ earlier.length }})
            </summary>
            <ul class="mt-3 divide-y text-sm">
                <li
                    v-for="a in earlier"
                    :key="a.id"
                    class="flex flex-wrap items-center justify-between gap-2 py-2"
                >
                    <span>
                        <strong>{{ a.name ?? a.phone }}</strong>,
                        {{ a.purpose }}, {{ day(a.date) }}
                    </span>
                    <span class="flex items-center gap-3">
                        <span class="text-muted-foreground capitalize">{{
                            a.status === 'booked' ? 'Date passed' : a.status
                        }}</span>
                        <Link
                            v-if="a.call_id"
                            :href="teamUrl(`/calling/calls/${a.call_id}`)"
                            class="text-primary hover:underline"
                            >Open call</Link
                        >
                        <template v-if="a.status === 'booked'">
                            <button
                                type="button"
                                class="text-primary hover:underline"
                                @click="mark(a, 'done')"
                            >
                                They came
                            </button>
                            <button
                                type="button"
                                class="text-primary hover:underline"
                                @click="mark(a, 'missed')"
                            >
                                Missed
                            </button>
                        </template>
                        <button
                            v-if="!a.is_test"
                            type="button"
                            class="text-primary hover:underline"
                            @click="book(a)"
                        >
                            Book again
                        </button>
                        <button
                            v-if="a.status !== 'booked' && a.date >= today"
                            type="button"
                            class="text-primary hover:underline"
                            @click="mark(a, 'booked')"
                        >
                            Restore
                        </button>
                    </span>
                </li>
            </ul>
        </details>
    </div>
</template>
