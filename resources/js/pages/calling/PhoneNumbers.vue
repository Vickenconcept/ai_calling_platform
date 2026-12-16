<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Phone, RotateCw, Search, Trash2 } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import AppModal from '@/components/calling/AppModal.vue';
import BuyNumberModal from '@/components/calling/BuyNumberModal.vue';
import type { Carrier } from '@/components/calling/BuyNumberModal.vue';
import EmptyState from '@/components/calling/EmptyState.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import SectionTabs from '@/components/calling/SectionTabs.vue';
import SelectField from '@/components/calling/SelectField.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
import Toggle from '@/components/calling/Toggle.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCallingNav } from '@/composables/useCallingNav';
import { useRegion } from '@/composables/useRegion';
import { useTeamUrl } from '@/composables/useTeamUrl';
import type { PhoneNumber } from '@/types';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Setup & billing', href: '#' }] },
});

const props = defineProps<{
    numbers: PhoneNumber[];
    carriers: Carrier[];
    agents: { id: number; name: string }[];
    routing: { default: string[]; countries: Record<string, string[]> };
    orders: {
        id: number;
        country: string;
        status: string;
        note: string | null;
        verification_url: string;
    }[];
    canManage: boolean;
    sharedNumbers: { id: number; e164: string }[];
    canGetOwn: boolean;
    requestedOwn: boolean;
    testNumber: string | null;
}>();
const { teamUrl } = useTeamUrl();
const { setupTabs } = useCallingNav();
const page = usePage();
const isAdmin = computed(() => page.props.auth.isAdmin);
const mineOpen = ref(false);
const buyOpen = ref(false);

const { info } = useRegion();
const mine = useForm({
    test_number: props.testNumber ?? '',
    confirm_test_number: false,
});
const saveMine = () =>
    mine.put(teamUrl('/calling/settings'), {
        preserveScroll: true,
        onSuccess: (done) => {
            if (!done.props.flash?.error) {
                mineOpen.value = false;
            }
        },
    });
const carrierLabel = (key: string) =>
    props.carriers.find((c) => c.key === key)?.label ?? key;
onMounted(() => {
    if (new URLSearchParams(window.location.search).has('get')) {
        buyOpen.value = props.canManage && props.canGetOwn;
    }
});
const answerOptions = computed(() => [
    { value: 'none', label: 'Nobody' },
    ...props.agents.map((a) => ({ value: String(a.id), label: a.name })),
]);
const setAnswering = (n: PhoneNumber, value: string) =>
    router.put(
        teamUrl(`/calling/numbers/${n.id}/answering`),
        { agent_id: value === 'none' ? null : Number(value) },
        { preserveScroll: true },
    );
const requestOwn = () =>
    router.post(
        teamUrl('/calling/numbers/request-own'),
        {},
        { preserveScroll: true },
    );
// Without a working number of its own, a workspace calls from the shared ones.
const usingShared = computed(
    () =>
        !props.numbers.some((n) => n.status === 'active') &&
        props.sharedNumbers.length > 0,
);
const retry = (n: PhoneNumber) =>
    router.post(
        teamUrl(`/calling/numbers/${n.id}/connect`),
        {},
        { preserveScroll: true },
    );
const remove = (n: PhoneNumber) =>
    confirm(`Remove ${n.e164}? A number bought here is given up.`) &&
    router.delete(teamUrl(`/calling/numbers/${n.id}`), {
        preserveScroll: true,
    });
</script>

<template>
    <Head title="Phone numbers" />
    <div class="flex flex-1 flex-col gap-6 p-6">
        <PageHeader
            title="Setup & billing"
            description="The numbers your agents call from."
        >
            <Button
                v-if="canManage && canGetOwn"
                variant="outline"
                class="rounded-full"
                @click="buyOpen = true"
                ><Search />Get a new number</Button
            >
            <Button
                variant="outline"
                class="rounded-full"
                @click="mineOpen = true"
                ><Phone />My test phone</Button
            >
        </PageHeader>
        <div><SectionTabs :tabs="setupTabs" /></div>

        <p class="text-sm text-muted-foreground">
            {{
                testNumber
                    ? `Test calls ring your phone: ${testNumber}.`
                    : 'Add your own phone under "My test phone" to hear your agent.'
            }}
        </p>

        <div v-if="usingShared" class="surface p-5">
            <h2 class="font-semibold">You're ready to call</h2>
            <p class="mt-1 text-sm text-muted-foreground">
                There is nothing to set up. Your calls go out from
                <span class="font-medium text-foreground tabular-nums">{{
                    sharedNumbers.map((n) => n.e164).join(', ')
                }}</span>.
            </p>
            <template v-if="canManage && !canGetOwn">
                <p
                    v-if="requestedOwn"
                    class="mt-3 text-sm text-muted-foreground"
                >
                    You asked for your own number. We will switch it on for you.
                </p>
                <Button
                    v-else
                    variant="outline"
                    class="mt-3 rounded-full"
                    @click="requestOwn"
                    >Ask for my own number</Button
                >
            </template>
        </div>

        <ul v-if="orders.length" class="space-y-2">
            <li
                v-for="o in orders"
                :key="o.id"
                class="flex flex-wrap items-center gap-3 surface p-4 text-sm"
            >
                <span class="font-medium">{{ o.country }} number</span>
                <StatusBadge :status="o.status" />
                <span class="text-muted-foreground">{{ o.note }}</span>
                <a
                    v-if="o.status === 'awaiting_documents'"
                    :href="o.verification_url"
                    class="ml-auto font-medium text-primary underline"
                    >Send documents</a
                >
            </li>
        </ul>

        <EmptyState
            v-if="!numbers.length && !usingShared"
            :title="canGetOwn ? 'No numbers yet' : 'Calling is not ready yet'"
            :description="
                canGetOwn
                    ? 'Get a number for your agent to call from.'
                    : 'We are setting up the calling number. Please check back soon.'
            "
        >
            <Button
                v-if="canManage && canGetOwn"
                class="rounded-full"
                @click="buyOpen = true"
                ><Search />Get a new number</Button
            >
            <Button
                v-else-if="canManage && !canGetOwn && !requestedOwn"
                variant="outline"
                class="rounded-full"
                @click="requestOwn"
                >Ask for my own number</Button
            >
        </EmptyState>
        <div
            v-if="numbers.length"
            class="grid gap-4 md:grid-cols-2 xl:grid-cols-3"
        >
            <div
                v-for="(n, i) in numbers"
                :key="n.id"
                class="surface-hover animate-rise surface p-5"
                :style="{ '--i': i }"
            >
                <div class="flex items-center justify-between">
                    <span
                        class="flex size-10 items-center justify-center rounded-xl bg-primary/10 text-primary"
                        ><Phone class="size-4"
                    /></span>
                    <StatusBadge :status="n.status" />
                </div>
                <div class="mt-3 text-lg font-semibold tabular-nums">
                    {{ n.e164 }}
                </div>
                <p
                    v-if="n.last_error"
                    class="mb-1 text-sm text-amber-600 dark:text-amber-300"
                >
                    {{ n.last_error }}
                </p>
                <div
                    v-if="canManage && n.status === 'active'"
                    class="my-2 grid gap-1"
                >
                    <Label>Who answers incoming calls</Label>
                    <SelectField
                        :model-value="String(n.inbound_agent_id ?? 'none')"
                        :options="answerOptions"
                        @update:model-value="
                            (value) => setAnswering(n, String(value))
                        "
                    />
                </div>
                <div
                    class="flex items-center justify-between text-sm text-muted-foreground"
                >
                    <span
                        >{{ n.label ?? 'No label'
                        }}<template v-if="isAdmin">
                            · {{ carrierLabel(n.telephony_provider) }}</template
                        ></span
                    >
                    <Button
                        v-if="canManage && n.status !== 'active'"
                        size="icon-sm"
                        variant="ghost"
                        class="ml-auto rounded-full"
                        aria-label="Retry connecting"
                        @click="retry(n)"
                        ><RotateCw
                    /></Button>
                    <Button
                        v-if="canManage"
                        size="icon-sm"
                        variant="ghost"
                        class="rounded-full"
                        aria-label="Remove"
                        @click="remove(n)"
                        ><Trash2
                    /></Button>
                </div>
            </div>
        </div>

        <AppModal
            v-model:open="mineOpen"
            title="My test phone"
            description="Your own phone. Agents ring it when you press Test call."
        >
            <form id="mine-form" class="grid gap-3" @submit.prevent="saveMine">
                <Label>Your phone number</Label>
                <Input
                    v-model="mine.test_number"
                    type="tel"
                    autocomplete="tel"
                    :placeholder="`+${info?.dial ?? '1'} …`"
                />
                <label class="flex items-center gap-2 text-sm">
                    <Toggle v-model="mine.confirm_test_number" />
                    This is my own phone
                </label>
                <p
                    v-if="page.props.flash?.error"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    {{ page.props.flash.error }}
                </p>
            </form>
            <template #footer>
                <Button variant="ghost" @click="mineOpen = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="mine-form"
                    class="rounded-full"
                    :disabled="
                        mine.processing ||
                        !mine.test_number ||
                        !mine.confirm_test_number
                    "
                    >Save</Button
                >
            </template>
        </AppModal>

        <BuyNumberModal
            v-model:open="buyOpen"
            :carriers="carriers"
            :routing="routing"
        />
    </div>
</template>
