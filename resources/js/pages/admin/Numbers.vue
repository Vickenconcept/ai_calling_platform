<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Check, Phone, Plus, RotateCw, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import BuyNumberModal from '@/components/calling/BuyNumberModal.vue';
import type { Carrier } from '@/components/calling/BuyNumberModal.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import RegisterNumberModal from '@/components/calling/RegisterNumberModal.vue';
import SectionTabs from '@/components/calling/SectionTabs.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
import Toggle from '@/components/calling/Toggle.vue';
import { Button } from '@/components/ui/button';
import { useCallingNav } from '@/composables/useCallingNav';
import { useTeamUrl } from '@/composables/useTeamUrl';

const { adminTabs } = useCallingNav();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Platform', href: '/admin/numbers' }],
    },
});

const props = defineProps<{
    sharedOn: boolean;
    ownForAll: boolean;
    buyingOpen: boolean;
    waiting: number;
    dependents: number;
    carriers: Carrier[];
    manualCarriers: { key: string; label: string; ready: boolean }[];
    workspaces: { id: number; name: string }[];
    routing: { default: string[]; countries: Record<string, string[]> };
    numbers: {
        id: number;
        e164: string;
        country: string | null;
        status: string;
        shared: boolean;
        last_error: string | null;
        capacity: number;
        in_use: number;
        custom_capacity: boolean;
    }[];
}>();

const sharing = computed(() =>
    props.sharedOn
        ? props.numbers.filter((n) => n.shared && n.status === 'active')
        : [],
);
const adding = ref(false);
const registering = ref(false);
const removing = ref<number | null>(null);
const keep = { preserveScroll: true };

const { teamUrl } = useTeamUrl();
const save = (values: Record<string, boolean>) =>
    router.put('/admin/numbers/settings', values, keep);
const share = (id: number, shared: boolean) =>
    router.put(`/admin/numbers/${id}`, { shared }, keep);
const setCapacity = (id: number, event: Event) => {
    const value = Number((event.target as HTMLInputElement).value);
    router.put(
        `/admin/numbers/${id}`,
        { max_concurrent: value > 0 ? value : null },
        keep,
    );
};
const retry = (id: number) =>
    router.post(`/admin/numbers/${id}/connect`, {}, keep);
const remove = (id: number) =>
    router.delete(`/admin/numbers/${id}`, {
        ...keep,
        onFinish: () => (removing.value = null),
    });

const accounts = computed(() =>
    props.dependents === 1 ? '1 account' : `${props.dependents} accounts`,
);
const ready = computed(() => props.numbers.find((n) => n.status === 'active'));
const steps = computed(() => [
    { label: 'Add a number', done: props.numbers.length > 0 },
    { label: 'It connects', done: !!ready.value },
    { label: 'Everyone calls from it', done: sharing.value.length > 0 },
]);

// The one thing to do now, with the button that does it.
const next = computed<{ text: string; action?: string; run?: () => void }>(
    () => {
        if (!props.sharedOn) {
            return {
                text: `The shared number is off, so ${accounts.value} without their own number cannot call.`,
                action: 'Turn it on',
                run: () => save({ shared_numbers: true }),
            };
        }

        if (sharing.value.length) {
            return {
                text: `All set. Accounts without their own number call from ${sharing.value.map((n) => n.e164).join(', ')}. Now try it with a test call.`,
                action: 'Make a test call',
                run: () => router.visit(teamUrl('/calling/agents')),
            };
        }

        if (!props.numbers.length) {
            return props.buyingOpen
                ? {
                      text: 'Start here: add the number everyone will call from.',
                      action: 'Add a number',
                      run: () => (adding.value = true),
                  }
                : {
                      text: 'Buying is closed, so you cannot add a number yet.',
                      action: 'Open buying',
                      run: () => save({ allow_number_purchase: true }),
                  };
        }

        const number = ready.value;

        if (number) {
            return {
                text: `${number.e164} is ready. Let everyone call from it.`,
                action: 'Share it',
                run: () => share(number.id, true),
            };
        }

        const stuck = props.numbers[0];

        return {
            text: `${stuck.e164} is not connected yet. If it stays like this, try again.`,
            action: 'Try again',
            run: () => retry(stuck.id),
        };
    },
);

// Switching off what people are calling from is confirmed first.
const stopping = ref<'all' | number | null>(null);
const toggleShared = (on: boolean) =>
    !on && sharing.value.length && props.dependents
        ? (stopping.value = 'all')
        : save({ shared_numbers: on });
const toggleNumber = (id: number, on: boolean) =>
    !on &&
    props.dependents &&
    sharing.value.length === 1 &&
    sharing.value[0].id === id
        ? (stopping.value = id)
        : share(id, on);
const confirmStop = () => {
    if (stopping.value === 'all') {
        save({ shared_numbers: false });
    } else if (stopping.value !== null) {
        share(stopping.value, false);
    }

    stopping.value = null;
};
</script>

<template>
    <Head title="Platform numbers" />
    <div class="flex flex-1 flex-col gap-6 p-6">
        <PageHeader
            title="Platform"
            description="The number everyone calls from, and who may buy their own."
        />
        <div><SectionTabs :tabs="adminTabs" /></div>

        <section
            class="rounded-xl border p-5"
            :class="
                sharing.length
                    ? 'border-emerald-500/30 bg-emerald-500/10'
                    : 'border-primary/30 bg-primary/5'
            "
        >
            <ol class="flex flex-wrap gap-x-5 gap-y-2 text-sm">
                <li
                    v-for="(step, i) in steps"
                    :key="step.label"
                    class="flex items-center gap-2"
                    :class="step.done ? '' : 'text-muted-foreground'"
                >
                    <span
                        class="flex size-5 items-center justify-center rounded-full text-xs font-semibold"
                        :class="
                            step.done ? 'bg-emerald-600 text-white' : 'bg-muted'
                        "
                    >
                        <Check v-if="step.done" class="size-3" />
                        <template v-else>{{ i + 1 }}</template>
                    </span>
                    {{ step.label }}
                </li>
            </ol>
            <div
                role="status"
                class="mt-4 flex flex-wrap items-center justify-between gap-3"
            >
                <p class="font-medium">{{ next.text }}</p>
                <Button
                    v-if="next.action"
                    class="rounded-full"
                    @click="next.run?.()"
                    >{{ next.action }}</Button
                >
            </div>
        </section>

        <div
            v-if="stopping !== null"
            role="alert"
            class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-destructive/40 bg-destructive/10 p-4 text-sm"
        >
            <p>
                {{ accounts }} without their own number will not be able to
                call. Turn it off anyway?
            </p>
            <div class="flex gap-2">
                <Button size="sm" variant="destructive" @click="confirmStop"
                    >Turn off</Button
                >
                <Button size="sm" variant="outline" @click="stopping = null"
                    >Keep it on</Button
                >
            </div>
        </div>

        <section class="divide-y surface px-5">
            <div class="flex items-center justify-between gap-4 py-4">
                <div>
                    <h2 class="font-semibold">Shared number</h2>
                    <p class="text-sm text-muted-foreground">
                        {{
                            sharedOn
                                ? `On: ${accounts} without their own number call from yours, with no setup.`
                                : `Off: ${accounts} without their own number cannot call.`
                        }}
                    </p>
                </div>
                <Toggle
                    :model-value="sharedOn"
                    aria-label="Shared number"
                    @update:model-value="
                        (value) => toggleShared(Boolean(value))
                    "
                />
            </div>
            <div class="flex items-center justify-between gap-4 py-4">
                <div>
                    <h2 class="font-semibold">
                        Anyone can buy their own number
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        {{
                            ownForAll
                                ? 'On: every account can buy a number and pays for it from their credit.'
                                : 'Off: only the accounts you allow can buy one. Open a person under Customers to allow them.'
                        }}
                    </p>
                </div>
                <Toggle
                    :model-value="ownForAll"
                    aria-label="Anyone can buy their own number"
                    @update:model-value="
                        (value) => save({ own_numbers_for_all: Boolean(value) })
                    "
                />
            </div>
            <div class="flex items-center justify-between gap-4 py-4">
                <div>
                    <h2 class="font-semibold">Number buying is open</h2>
                    <p class="text-sm text-muted-foreground">
                        {{
                            buyingOpen
                                ? 'On: allowed accounts, and you, can buy numbers.'
                                : 'Off: nobody can buy a number, you included.'
                        }}
                    </p>
                </div>
                <Toggle
                    :model-value="buyingOpen"
                    aria-label="Number buying is open"
                    @update:model-value="
                        (value) =>
                            save({ allow_number_purchase: Boolean(value) })
                    "
                />
            </div>
        </section>

        <section class="surface p-5">
            <div class="flex items-center justify-between gap-3">
                <h2 class="font-semibold">Your numbers</h2>
                <div class="flex gap-2">
                    <Button
                        v-if="manualCarriers.length"
                        variant="outline"
                        size="sm"
                        class="rounded-full"
                        @click="registering = true"
                        >Add one you have</Button
                    >
                    <Button
                        v-if="numbers.length"
                        variant="outline"
                        size="sm"
                        class="rounded-full"
                        @click="adding = true"
                        ><Plus />Add another</Button
                    >
                </div>
            </div>
            <p
                v-if="!numbers.length"
                class="mt-3 text-sm text-muted-foreground"
            >
                You have no numbers yet.
            </p>
            <ul v-else class="mt-2 divide-y">
                <li v-for="n in numbers" :key="n.id" class="py-3">
                    <div class="flex flex-wrap items-center gap-3">
                        <span
                            class="flex size-9 items-center justify-center rounded-xl bg-primary/10 text-primary"
                            ><Phone class="size-4"
                        /></span>
                        <span class="font-medium tabular-nums">{{
                            n.e164
                        }}</span>
                        <span class="text-sm text-muted-foreground">{{
                            n.country
                        }}</span>
                        <StatusBadge :status="n.status" />

                        <div class="ml-auto flex items-center gap-2 text-sm">
                            <template v-if="removing === n.id">
                                <span>Remove it for everyone?</span>
                                <Button
                                    size="sm"
                                    variant="destructive"
                                    @click="remove(n.id)"
                                    >Remove</Button
                                >
                                <Button
                                    size="sm"
                                    variant="outline"
                                    @click="removing = null"
                                    >Keep</Button
                                >
                            </template>
                            <template v-else>
                                <span
                                    class="text-muted-foreground tabular-nums"
                                    >{{ n.in_use }} of
                                    <input
                                        :value="n.capacity"
                                        type="number"
                                        min="1"
                                        max="500"
                                        :aria-label="`Most calls at once on ${n.e164}`"
                                        class="w-14 rounded-md border bg-card px-1.5 py-0.5 text-center text-foreground"
                                        @change="setCapacity(n.id, $event)"
                                    />
                                    at once</span
                                >
                                <span class="text-muted-foreground"
                                    >Everyone calls from this</span
                                >
                                <Toggle
                                    :model-value="n.shared"
                                    :aria-label="`Everyone calls from ${n.e164}`"
                                    @update:model-value="
                                        (value) =>
                                            toggleNumber(n.id, Boolean(value))
                                    "
                                />
                                <Button
                                    v-if="n.status !== 'active'"
                                    size="icon-sm"
                                    variant="ghost"
                                    aria-label="Retry connecting"
                                    @click="retry(n.id)"
                                    ><RotateCw
                                /></Button>
                                <Button
                                    size="icon-sm"
                                    variant="ghost"
                                    aria-label="Remove"
                                    @click="removing = n.id"
                                    ><Trash2
                                /></Button>
                            </template>
                        </div>
                    </div>
                    <p
                        v-if="n.last_error"
                        class="mt-1 text-sm text-amber-700 dark:text-amber-300"
                    >
                        {{ n.last_error }}
                    </p>
                </li>
            </ul>
        </section>

        <p v-if="waiting" class="text-sm">
            <Link
                href="/admin/users?filter=requests"
                class="font-medium text-primary underline"
                >{{ waiting }} asked for their own number</Link
            >
        </p>

        <RegisterNumberModal
            v-model:open="registering"
            :carriers="manualCarriers"
            :workspaces="workspaces"
        />
        <BuyNumberModal
            v-model:open="adding"
            :carriers="carriers"
            :routing="routing"
            share
        />
    </div>
</template>
