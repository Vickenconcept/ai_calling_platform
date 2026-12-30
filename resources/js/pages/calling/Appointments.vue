<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    ArrowRightLeft,
    CalendarCheck,
    CalendarClock,
    CalendarDays,
    CalendarX,
    Check,
    CircleAlert,
    Clock,
    Mail,
    Pencil,
    Phone,
    PhoneCall,
    Plus,
    RotateCcw,
    UserRound,
    UserX,
    X,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import AppModal from '@/components/calling/AppModal.vue';
import BookAppointmentModal from '@/components/calling/BookAppointmentModal.vue';
import type { Again } from '@/components/calling/BookAppointmentModal.vue';
import BookingHoursModal from '@/components/calling/BookingHoursModal.vue';
import type { Booking } from '@/components/calling/BookingHoursModal.vue';
import EmptyState from '@/components/calling/EmptyState.vue';
import InitialsAvatar from '@/components/calling/InitialsAvatar.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import SimplePager from '@/components/calling/SimplePager.vue';
import StatCard from '@/components/calling/StatCard.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTeamUrl } from '@/composables/useTeamUrl';
import type { Paginated } from '@/types';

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
    booked_by: string | null;
};
type Tab = 'upcoming' | 'update' | 'past' | 'cancelled';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Appointments', href: '#' }] },
});
const props = defineProps<{
    tab: Tab;
    counts: Record<Tab, number>;
    figures: { today: number; week: number; calls: number };
    appointments: Paginated<Appointment>;
    today: string;
    booking: Booking;
    reading: boolean;
    reminders: boolean;
}>();
const { teamUrl } = useTeamUrl();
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

const tabs = [
    { key: 'upcoming', label: 'Upcoming', icon: CalendarClock },
    { key: 'update', label: 'Needs update', icon: CircleAlert },
    { key: 'past', label: 'Past', icon: CalendarCheck },
    { key: 'cancelled', label: 'Cancelled', icon: CalendarX },
] as const;
const empty: Record<Tab, { title: string; description: string }> = {
    upcoming: {
        title: 'Nothing coming up',
        description:
            'When someone agrees a day on a call, it is booked here by itself. You can also book one yourself.',
    },
    update: {
        title: 'All up to date',
        description:
            'Appointments whose day has passed, and people asking to move, wait here for you.',
    },
    past: {
        title: 'No past appointments',
        description:
            'Once you say who came and who did not, they are kept here.',
    },
    cancelled: {
        title: 'Nothing cancelled',
        description: 'Cancelled appointments are kept here.',
    },
};
const show = (tab: Tab, page = 1) =>
    teamUrl(
        `/calling/appointments?tab=${tab}${page > 1 ? `&page=${page}` : ''}`,
    );

// Dates arrive as the workspace's own calendar days, so they are read as UTC and never shifted.
const day = (date: string) => {
    const gap =
        (Date.parse(date) - Date.parse(props.today)) / (24 * 60 * 60 * 1000);

    if (Math.abs(gap) <= 1) {
        return ['Yesterday', 'Today', 'Tomorrow'][gap + 1];
    }

    return new Date(date).toLocaleDateString('en', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year:
            date.slice(0, 4) === props.today.slice(0, 4)
                ? undefined
                : 'numeric',
        timeZone: 'UTC',
    });
};
const clock = (time: string) => {
    const [h, m] = time.split(':').map(Number);

    return `${h % 12 || 12}:${String(m).padStart(2, '0')} ${h < 12 ? 'AM' : 'PM'}`;
};
const days = computed(() => {
    const groups: { date: string; items: Appointment[] }[] = [];

    for (const a of props.appointments.data) {
        if (groups.at(-1)?.date !== a.date) {
            groups.push({ date: a.date, items: [] });
        }

        groups.at(-1)!.items.push(a);
    }

    return groups;
});
const looks = {
    booked: {
        label: 'Booked',
        icon: CalendarClock,
        badge: 'bg-sky-500/12 text-sky-700 dark:text-sky-300',
        bar: 'bg-sky-500',
    },
    done: {
        label: 'Came',
        icon: Check,
        badge: 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-300',
        bar: 'bg-emerald-500',
    },
    missed: {
        label: 'Did not come',
        icon: UserX,
        badge: 'bg-amber-500/15 text-amber-800 dark:text-amber-200',
        bar: 'bg-amber-500',
    },
    cancelled: {
        label: 'Cancelled',
        icon: X,
        badge: 'bg-rose-500/12 text-rose-700 dark:text-rose-300',
        bar: 'bg-rose-400',
    },
};

const put = (a: Appointment, data: Record<string, string>) =>
    router.put(teamUrl(`/calling/appointments/${a.id}`), data, {
        preserveScroll: true,
    });
const mark = (a: Appointment, status: Appointment['status']) =>
    put(a, { status });
// The caller asked for another time that was already taken, so a person decides.
const move = (a: Appointment) => {
    const [date, time] = a.asked!.split(' ');
    put(a, { date, time });
};
const changing = ref<Appointment | null>(null);
const form = useForm({ date: '', time: '' });
const change = (a: Appointment) => {
    changing.value = a;
    form.date = a.date;
    form.time = a.time ?? '';
    form.clearErrors();
};
const save = () =>
    form
        .transform((data) => ({ date: data.date, time: data.time || null }))
        .put(teamUrl(`/calling/appointments/${changing.value!.id}`), {
            preserveScroll: true,
            onSuccess: () => (changing.value = null),
        });
</script>

<template>
    <Head title="Appointments" />
    <div class="flex flex-1 flex-col gap-6 p-4 sm:p-6">
        <PageHeader
            title="Appointments"
            description="Agreed on a call? It is booked here by itself. You can also book by hand."
        >
            <Button
                variant="outline"
                class="rounded-full"
                @click="hoursOpen = true"
                ><Clock />Opening hours</Button
            >
            <Button class="rounded-full shadow-xs" @click="book()"
                ><Plus />Book appointment</Button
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

        <p
            v-if="!reading"
            class="flex items-start gap-2.5 rounded-2xl border border-amber-500/40 bg-amber-500/10 px-4 py-3 text-sm"
        >
            <CircleAlert
                class="mt-0.5 size-4 shrink-0 text-amber-600 dark:text-amber-300"
            />
            <span
                >Calls are not being read, so appointments agreed on calls are
                not booked. See
                <Link
                    :href="teamUrl('/calling/integrations')"
                    class="font-medium text-primary hover:underline"
                    >Setup &amp; billing</Link
                >.</span
            >
        </p>

        <section class="grid gap-3 sm:grid-cols-3 sm:gap-4">
            <StatCard
                :index="0"
                :icon="CalendarCheck"
                tone="emerald"
                label="Today"
                :value="figures.today"
            />
            <StatCard
                :index="1"
                :icon="CalendarDays"
                label="Next 7 days"
                :value="figures.week"
            />
            <StatCard
                :index="2"
                :icon="PhoneCall"
                tone="violet"
                label="Booked from calls, last 30 days"
                :value="figures.calls"
            />
        </section>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <nav
                aria-label="Appointments"
                class="inline-flex max-w-full [scrollbar-width:none] gap-1 overflow-x-auto rounded-full border bg-card/70 p-1 shadow-sm"
            >
                <Link
                    v-for="t in tabs"
                    :key="t.key"
                    :href="show(t.key)"
                    preserve-scroll
                    :aria-current="tab === t.key ? 'page' : undefined"
                    class="inline-flex items-center gap-2 rounded-full px-3 py-1.5 text-sm font-medium whitespace-nowrap transition-colors"
                    :class="
                        tab === t.key
                            ? 'bg-primary text-primary-foreground shadow-xs'
                            : 'text-muted-foreground hover:bg-accent hover:text-foreground'
                    "
                >
                    <component :is="t.icon" class="size-4 max-sm:hidden" />
                    {{ t.label }}
                    <span
                        v-if="counts[t.key]"
                        class="rounded-full px-1.5 text-xs tabular-nums"
                        :class="
                            tab === t.key
                                ? 'bg-white/20'
                                : t.key === 'update'
                                  ? 'bg-amber-500/20 text-amber-800 dark:text-amber-200'
                                  : 'bg-muted'
                        "
                        >{{ counts[t.key] }}</span
                    >
                </Link>
            </nav>
            <p
                v-if="reminders"
                class="flex items-center gap-1.5 text-sm text-muted-foreground"
            >
                <Mail class="size-4" />
                You get an email the evening before
            </p>
        </div>

        <EmptyState v-if="!appointments.data.length" v-bind="empty[tab]">
            <Button
                v-if="tab === 'upcoming'"
                class="rounded-full"
                @click="book()"
                ><Plus />Book appointment</Button
            >
        </EmptyState>

        <section v-for="group in days" :key="group.date" class="grid gap-3">
            <h2 class="flex items-center gap-2 text-sm font-semibold">
                <CalendarDays class="size-4 text-primary" />
                {{ day(group.date) }}
                <span class="font-normal text-muted-foreground">{{
                    group.items.length
                }}</span>
            </h2>
            <article
                v-for="a in group.items"
                :key="a.id"
                class="relative animate-rise overflow-hidden surface p-4 pl-5"
            >
                <span
                    class="absolute inset-y-0 left-0 w-1"
                    :class="looks[a.status].bar"
                    aria-hidden="true"
                />
                <div class="flex flex-wrap items-center gap-x-4 gap-y-3">
                    <div class="w-22 shrink-0">
                        <p class="font-semibold tabular-nums">
                            {{ a.time ? clock(a.time) : 'Any time' }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{ a.length ? `${a.length} min` : 'No time said' }}
                        </p>
                    </div>
                    <InitialsAvatar
                        :name="a.name ?? a.phone ?? '?'"
                        class="max-sm:hidden"
                    />
                    <div class="min-w-0 flex-1 basis-48">
                        <p class="flex flex-wrap items-center gap-2">
                            <span class="truncate font-semibold">{{
                                a.name ?? 'Name not given'
                            }}</span>
                            <span
                                class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium"
                                :class="looks[a.status].badge"
                                ><component
                                    :is="looks[a.status].icon"
                                    class="size-3"
                                />{{ looks[a.status].label }}</span
                            >
                            <span
                                v-if="a.is_test"
                                class="rounded-full bg-muted px-2 py-0.5 text-xs"
                                >Test</span
                            >
                        </p>
                        <p class="mt-0.5 text-sm">{{ a.purpose }}</p>
                        <p
                            class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground"
                        >
                            <a
                                v-if="a.phone"
                                :href="`tel:${a.phone}`"
                                class="inline-flex items-center gap-1 tabular-nums hover:text-foreground"
                                ><Phone class="size-3" />{{ a.phone }}</a
                            >
                            <Link
                                v-if="a.call_id"
                                :href="teamUrl(`/calling/calls/${a.call_id}`)"
                                class="inline-flex items-center gap-1 text-primary hover:underline"
                                ><PhoneCall class="size-3" />Booked from a call.
                                Open it</Link
                            >
                            <span
                                v-else-if="a.booked_by"
                                class="inline-flex items-center gap-1"
                                ><UserRound class="size-3" />Booked by
                                {{ a.booked_by }}</span
                            >
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <template v-if="a.status === 'booked'">
                            <template v-if="a.started">
                                <Button
                                    size="sm"
                                    class="rounded-full bg-emerald-600 text-white hover:bg-emerald-700"
                                    @click="mark(a, 'done')"
                                    ><Check />Came</Button
                                >
                                <Button
                                    size="sm"
                                    variant="outline"
                                    class="rounded-full border-amber-500/50 text-amber-800 hover:bg-amber-500/10 dark:text-amber-200"
                                    @click="mark(a, 'missed')"
                                    ><UserX />Did not come</Button
                                >
                            </template>
                            <Button
                                size="sm"
                                variant="outline"
                                class="rounded-full"
                                @click="change(a)"
                                ><Pencil />Change time</Button
                            >
                            <Button
                                size="sm"
                                variant="ghost"
                                class="rounded-full text-rose-700 hover:bg-rose-500/10 hover:text-rose-700 dark:text-rose-300"
                                @click="mark(a, 'cancelled')"
                                ><X />Cancel</Button
                            >
                        </template>
                        <template v-else>
                            <Button
                                v-if="a.date >= today"
                                size="sm"
                                variant="ghost"
                                class="rounded-full"
                                title="Put it back as booked"
                                @click="mark(a, 'booked')"
                                ><RotateCcw />Restore</Button
                            >
                            <Button
                                v-if="!a.is_test"
                                size="sm"
                                variant="outline"
                                class="rounded-full"
                                @click="book(a)"
                                ><Plus />Book again</Button
                            >
                        </template>
                    </div>
                </div>
                <div
                    v-if="a.asked"
                    class="mt-3 flex flex-wrap items-center gap-3 rounded-xl bg-amber-500/10 px-3 py-2 text-sm"
                >
                    <ArrowRightLeft
                        class="size-4 shrink-0 text-amber-600 dark:text-amber-300"
                    />
                    <p class="min-w-0 flex-1 basis-48">
                        Asked to move to
                        <strong
                            >{{ day(a.asked.slice(0, 10)) }},
                            {{ clock(a.asked.slice(11)) }}</strong
                        >. Someone else already has that time.
                    </p>
                    <Button size="sm" class="rounded-full" @click="move(a)"
                        >Move anyway</Button
                    >
                </div>
            </article>
        </section>
        <SimplePager
            :page="appointments.current_page"
            :last-page="appointments.last_page"
            @go="(n) => router.get(show(tab, n))"
        />

        <AppModal
            :open="!!changing"
            title="Change time"
            :description="
                changing
                    ? `${changing.name ?? changing.phone ?? 'This person'}, ${changing.purpose}. Let them know about the new time.`
                    : undefined
            "
            @update:open="changing = null"
        >
            <form
                id="change-time"
                class="grid gap-4 sm:grid-cols-2"
                @submit.prevent="save"
            >
                <div class="grid gap-2">
                    <Label for="change-date">Day</Label>
                    <Input
                        id="change-date"
                        v-model="form.date"
                        type="date"
                        required
                    />
                </div>
                <div class="grid gap-2">
                    <Label for="change-clock">Time (optional)</Label>
                    <Input id="change-clock" v-model="form.time" type="time" />
                </div>
                <p
                    v-if="form.errors.date || form.errors.time"
                    role="alert"
                    class="text-sm text-destructive sm:col-span-2"
                >
                    {{ form.errors.date ?? form.errors.time }}
                </p>
            </form>
            <template #footer>
                <Button variant="ghost" @click="changing = null">Close</Button>
                <Button
                    type="submit"
                    form="change-time"
                    class="rounded-full"
                    :disabled="form.processing"
                    >Save</Button
                >
            </template>
        </AppModal>
    </div>
</template>
