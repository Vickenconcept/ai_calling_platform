<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Check,
    Globe,
    Phone,
    Plus,
    RotateCw,
    SlidersHorizontal,
    Trash2,
    Users,
} from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import AppModal from '@/components/calling/AppModal.vue';
import BuyNumberModal from '@/components/calling/BuyNumberModal.vue';
import type { Carrier } from '@/components/calling/BuyNumberModal.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import RegisterNumberModal from '@/components/calling/RegisterNumberModal.vue';
import SectionTabs from '@/components/calling/SectionTabs.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
import Toggle from '@/components/calling/Toggle.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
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
        carrier: string | null;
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
// Opened from a customer's request: the number is added for that workspace.
const registerFor = ref<string | null>(null);
onMounted(() => {
    registerFor.value = new URLSearchParams(window.location.search).get(
        'register',
    );
    registering.value = registerFor.value !== null;
});
type Row = (typeof props.numbers)[number];
const removing = ref<Row | null>(null);
const limiting = ref<Row | null>(null);
const limit = ref('');
const keep = { preserveScroll: true };

const { teamUrl } = useTeamUrl();
const save = (values: Record<string, boolean>) =>
    router.put('/admin/numbers/settings', values, keep);
const share = (id: number, shared: boolean) =>
    router.put(`/admin/numbers/${id}`, { shared }, keep);
const openLimit = (n: Row) => {
    limiting.value = n;
    limit.value = String(n.capacity);
};
const saveLimit = (useDefault = false) => {
    const n = limiting.value;
    const value = Number(limit.value);

    if (!n) {
        return;
    }

    router.put(
        `/admin/numbers/${n.id}`,
        { max_concurrent: useDefault || !(value > 0) ? null : value },
        { ...keep, onSuccess: () => (limiting.value = null) },
    );
};
const usage = (n: Row) =>
    Math.min(100, Math.round((n.in_use / Math.max(1, n.capacity)) * 100));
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

        <section class="overflow-hidden surface">
            <div
                class="flex flex-wrap items-center justify-between gap-3 border-b p-5"
            >
                <div>
                    <h2 class="font-semibold">Your numbers</h2>
                    <p class="text-sm text-muted-foreground">
                        Every number the platform owns, and how busy it is right
                        now.
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button
                        v-if="manualCarriers.length"
                        variant="outline"
                        class="rounded-full"
                        @click="
                            registerFor = null;
                            registering = true;
                        "
                        ><Phone />Add one you have</Button
                    >
                    <Button class="rounded-full" @click="adding = true"
                        ><Plus />Buy a number</Button
                    >
                </div>
            </div>

            <p
                v-if="!numbers.length"
                class="p-8 text-center text-sm text-muted-foreground"
            >
                You have no numbers yet. Buy one, or add one you already have.
            </p>
            <div v-else class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-sm">
                    <thead>
                        <tr
                            class="bg-muted/50 text-left text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                        >
                            <th class="px-5 py-3">Number</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">Calls right now</th>
                            <th class="px-3 py-3">Who can use it</th>
                            <th class="px-5 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="n in numbers"
                            :key="n.id"
                            class="align-top transition hover:bg-muted/30"
                        >
                            <td class="px-5 py-4">
                                <div class="flex items-center gap-3">
                                    <span
                                        class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary"
                                        ><Phone class="size-4"
                                    /></span>
                                    <div>
                                        <p class="font-semibold tabular-nums">
                                            {{ n.e164 }}
                                        </p>
                                        <p
                                            class="text-xs text-muted-foreground"
                                        >
                                            {{ n.country ?? 'Unknown country'
                                            }}<template v-if="n.carrier">
                                                · {{ n.carrier }}</template
                                            >
                                        </p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-3 py-4">
                                <StatusBadge :status="n.status" />
                                <p
                                    v-if="n.last_error"
                                    class="mt-1.5 max-w-52 text-xs text-amber-700 dark:text-amber-300"
                                >
                                    {{ n.last_error }}
                                </p>
                            </td>
                            <td class="px-3 py-4">
                                <div class="w-44">
                                    <div
                                        class="mb-1.5 flex items-baseline justify-between"
                                    >
                                        <span
                                            class="font-semibold tabular-nums"
                                            >{{ n.in_use }}</span
                                        >
                                        <span
                                            class="text-xs text-muted-foreground"
                                            >of {{ n.capacity }} at once</span
                                        >
                                    </div>
                                    <div
                                        class="h-2 overflow-hidden rounded-full bg-muted"
                                        role="progressbar"
                                        :aria-valuenow="usage(n)"
                                        aria-valuemin="0"
                                        aria-valuemax="100"
                                        :aria-label="`${n.e164} is ${usage(n)}% busy`"
                                    >
                                        <div
                                            class="h-full rounded-full transition-all"
                                            :class="
                                                usage(n) >= 90
                                                    ? 'bg-red-500'
                                                    : usage(n) >= 60
                                                      ? 'bg-amber-500'
                                                      : 'bg-emerald-500'
                                            "
                                            :style="{
                                                width: `${Math.max(usage(n), n.in_use ? 4 : 0)}%`,
                                            }"
                                        />
                                    </div>
                                </div>
                            </td>
                            <td class="px-3 py-4">
                                <div class="flex items-center gap-3">
                                    <Toggle
                                        :model-value="n.shared"
                                        :aria-label="`Everyone can call from ${n.e164}`"
                                        @update:model-value="
                                            (value) =>
                                                toggleNumber(
                                                    n.id,
                                                    Boolean(value),
                                                )
                                        "
                                    />
                                    <span
                                        class="flex items-center gap-1.5 text-sm"
                                        :class="
                                            n.shared
                                                ? 'font-medium text-primary'
                                                : 'text-muted-foreground'
                                        "
                                    >
                                        <component
                                            :is="n.shared ? Globe : Users"
                                            class="size-4"
                                        />
                                        {{ n.shared ? 'Everyone' : 'Only you' }}
                                    </span>
                                </div>
                            </td>
                            <td class="px-5 py-4">
                                <div class="flex justify-end gap-2">
                                    <Button
                                        v-if="n.status !== 'active'"
                                        size="sm"
                                        class="rounded-full bg-amber-500 text-white hover:bg-amber-600"
                                        @click="retry(n.id)"
                                        ><RotateCw />Try again</Button
                                    >
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        class="rounded-full border-primary/30 text-primary hover:bg-primary/10"
                                        title="Most calls at once"
                                        @click="openLimit(n)"
                                        ><SlidersHorizontal /><span
                                            class="max-xl:sr-only"
                                            >Limit</span
                                        ></Button
                                    >
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        class="rounded-full border-red-500/30 text-red-600 hover:bg-red-500/10 hover:text-red-600"
                                        title="Remove this number"
                                        @click="removing = n"
                                        ><Trash2 /><span class="max-xl:sr-only"
                                            >Remove</span
                                        ></Button
                                    >
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <AppModal
            :open="!!limiting"
            title="Most calls at once"
            :description="
                limiting
                    ? `How many calls ${limiting.e164} may carry at the same moment. When it is full, calls move to another shared number.`
                    : undefined
            "
            @update:open="(value) => !value && (limiting = null)"
        >
            <form
                id="limit-form"
                class="grid gap-3"
                @submit.prevent="saveLimit()"
            >
                <Input
                    v-model="limit"
                    placeholder="e.g. 50"
                    type="number"
                    min="1"
                    max="500"
                    aria-label="Most calls at once"
                />
                <p class="text-sm text-muted-foreground">
                    Calls from one number also start one second apart.
                </p>
            </form>
            <template #footer>
                <Button
                    v-if="limiting?.custom_capacity"
                    variant="ghost"
                    @click="saveLimit(true)"
                    >Use the usual limit</Button
                >
                <Button variant="outline" @click="limiting = null"
                    >Cancel</Button
                >
                <Button type="submit" form="limit-form">Save</Button>
            </template>
        </AppModal>

        <AppModal
            :open="!!removing"
            title="Remove this number?"
            :description="
                removing
                    ? `${removing.e164} stops working for everyone who calls from it. This cannot be undone.`
                    : undefined
            "
            @update:open="(value) => !value && (removing = null)"
        >
            <template #footer>
                <Button variant="outline" @click="removing = null"
                    >Keep it</Button
                >
                <Button
                    variant="destructive"
                    @click="removing && remove(removing.id)"
                    ><Trash2 />Remove number</Button
                >
            </template>
        </AppModal>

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
            :workspace="registerFor"
        />
        <BuyNumberModal
            v-model:open="adding"
            :carriers="carriers"
            :routing="routing"
            share
        />
    </div>
</template>
