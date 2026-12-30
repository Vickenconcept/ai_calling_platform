<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { X } from '@lucide/vue';
import { ref } from 'vue';
import AppModal from '@/components/calling/AppModal.vue';
import TimeSelect from '@/components/calling/TimeSelect.vue';
import Toggle from '@/components/calling/Toggle.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTeamUrl } from '@/composables/useTeamUrl';

/** Times are minutes after midnight, as the server keeps them. */
export type Booking = {
    days: string[];
    opens: number;
    closes: number;
    lunch: { start: number; end: number } | null;
    services: string[];
    lengths: number[];
};

const props = defineProps<{ booking: Booking }>();
const open = defineModel<boolean>('open', { required: true });
const { teamUrl } = useTeamUrl();

const allDays = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
const allLengths = [15, 30, 45, 60, 90, 120];
const clock = (minutes: number) =>
    `${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`;

const form = useForm({
    days: [...props.booking.days],
    opens: clock(props.booking.opens),
    closes: clock(props.booking.closes),
    break: props.booking.lunch !== null,
    break_start: clock(props.booking.lunch?.start ?? 780),
    break_end: clock(props.booking.lunch?.end ?? 840),
    services: [...props.booking.services],
    lengths: [...props.booking.lengths],
});
const service = ref('');
const toggle = <T,>(list: T[], item: T) =>
    list.includes(item) ? list.filter((x) => x !== item) : [...list, item];
const addService = () => {
    const name = service.value.trim();

    if (
        name &&
        !form.services.some((s) => s.toLowerCase() === name.toLowerCase())
    ) {
        form.services.push(name);
    }

    service.value = '';
};
const save = () => {
    addService();
    form.put(teamUrl('/calling/appointments/hours'), {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
};
</script>

<template>
    <AppModal
        v-model:open="open"
        title="Opening hours"
        description="When your team can book appointments, here or in the phone app."
    >
        <form
            id="booking-hours"
            class="grid gap-5 sm:grid-cols-2"
            @submit.prevent="save"
        >
            <div class="grid gap-2 sm:col-span-2">
                <Label>Open on</Label>
                <div class="flex flex-wrap gap-1.5">
                    <Button
                        v-for="d in allDays"
                        :key="d"
                        type="button"
                        size="sm"
                        class="rounded-full"
                        :variant="form.days.includes(d) ? 'default' : 'outline'"
                        :aria-pressed="form.days.includes(d)"
                        @click="form.days = toggle(form.days, d)"
                        >{{ d }}</Button
                    >
                </div>
            </div>
            <div class="grid gap-2">
                <Label>Opens</Label><TimeSelect v-model="form.opens" />
            </div>
            <div class="grid gap-2">
                <Label>Closes</Label><TimeSelect v-model="form.closes" />
            </div>
            <div class="flex items-center justify-between sm:col-span-2">
                <Label>Daily break</Label
                ><Toggle v-model="form.break" aria-label="Daily break" />
            </div>
            <template v-if="form.break">
                <div class="grid gap-2">
                    <Label>Break starts</Label
                    ><TimeSelect v-model="form.break_start" />
                </div>
                <div class="grid gap-2">
                    <Label>Break ends</Label
                    ><TimeSelect v-model="form.break_end" />
                </div>
            </template>
            <div class="grid gap-2 sm:col-span-2">
                <Label>Appointment lengths</Label>
                <div class="flex flex-wrap gap-1.5">
                    <Button
                        v-for="n in allLengths"
                        :key="n"
                        type="button"
                        size="sm"
                        class="rounded-full"
                        :variant="
                            form.lengths.includes(n) ? 'default' : 'outline'
                        "
                        :aria-pressed="form.lengths.includes(n)"
                        @click="form.lengths = toggle(form.lengths, n)"
                        >{{ n }} min</Button
                    >
                </div>
            </div>
            <div class="grid gap-2 sm:col-span-2">
                <Label for="service">What people book</Label>
                <div v-if="form.services.length" class="flex flex-wrap gap-1.5">
                    <span
                        v-for="s in form.services"
                        :key="s"
                        class="flex items-center gap-1 rounded-full bg-muted px-3 py-1 text-sm"
                        >{{ s }}
                        <button
                            type="button"
                            :aria-label="`Remove ${s}`"
                            @click="form.services = toggle(form.services, s)"
                        >
                            <X class="size-3.5" />
                        </button>
                    </span>
                </div>
                <div class="flex gap-2">
                    <Input
                        id="service"
                        v-model="service"
                        maxlength="60"
                        placeholder="Like Consultation"
                        @keydown.enter.prevent="addService"
                    />
                    <Button type="button" variant="outline" @click="addService"
                        >Add</Button
                    >
                </div>
            </div>
            <p
                v-for="(message, field) in form.errors"
                :key="field"
                role="alert"
                class="text-sm text-destructive sm:col-span-2"
            >
                {{ message }}
            </p>
        </form>
        <template #footer>
            <Button variant="ghost" @click="open = false">Close</Button>
            <Button
                type="submit"
                form="booking-hours"
                :disabled="form.processing"
                >Save</Button
            >
        </template>
    </AppModal>
</template>
