<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Clock, Phone, RotateCw, Search, Send, Trash2 } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import BuyNumberModal from '@/components/calling/BuyNumberModal.vue';
import type { Carrier } from '@/components/calling/BuyNumberModal.vue';
import CountrySelect from '@/components/calling/CountrySelect.vue';
import EmptyState from '@/components/calling/EmptyState.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import SectionTabs from '@/components/calling/SectionTabs.vue';
import SelectField from '@/components/calling/SelectField.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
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
    usesPlatformNumbers: boolean;
    canGetOwn: boolean;
    requestedOwn: boolean;
    setupRequested: string | null;
}>();
const { teamUrl } = useTeamUrl();
const { setupTabs } = useCallingNav();
const page = usePage();
const isAdmin = computed(() => page.props.auth.isAdmin);
const buyOpen = ref(false);

const own = computed(() => page.props.auth.ownNumbers);
const { country: homeCountry, countryName } = useRegion();
const ask = useForm({
    country: homeCountry.value ?? 'US',
    business: '',
    reason: '',
});
const requestOwn = () =>
    ask.post(teamUrl('/calling/numbers/request-own'), {
        preserveScroll: true,
    });
const carrierLabel = (key: string) =>
    props.carriers.find((c) => c.key === key)?.label ?? key;
onMounted(() => {
    if (new URLSearchParams(window.location.search).has('get')) {
        buyOpen.value = props.canManage && props.canGetOwn;
    }
});
const answerOptions = computed(() => [
    { value: 'none', label: 'Only people we called, ringing back' },
    ...props.agents.map((a) => ({ value: String(a.id), label: a.name })),
]);
const setAnswering = (n: PhoneNumber, value: string) =>
    router.put(
        teamUrl(`/calling/numbers/${n.id}/answering`),
        { agent_id: value === 'none' ? null : Number(value) },
        { preserveScroll: true },
    );
// Without a working number of its own, a workspace calls from the shared ones.
const usingShared = computed(
    () =>
        !props.numbers.some((n) => n.status === 'active') &&
        props.usesPlatformNumbers,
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
    <Head :title="own ? 'Phone numbers' : 'Request a number'" />
    <div class="flex flex-1 flex-col gap-6 p-6">
        <PageHeader
            title="Setup & billing"
            :description="
                own
                    ? 'The numbers your agents call from.'
                    : 'Want a number that is only yours? Ask here.'
            "
        >
            <Button
                v-if="canManage && canGetOwn && !usingShared"
                variant="outline"
                class="rounded-full"
                @click="buyOpen = true"
                ><Search />Get a new number</Button
            >
        </PageHeader>
        <div><SectionTabs :tabs="setupTabs" /></div>

        <div v-if="!own" class="max-w-xl animate-rise surface p-5 sm:p-6">
            <div v-if="requestedOwn" class="flex gap-3">
                <span
                    class="grid size-10 shrink-0 place-items-center rounded-xl bg-amber-500/15 text-amber-600 dark:text-amber-300"
                    ><Clock class="size-5"
                /></span>
                <div>
                    <h2 class="font-semibold">Request sent</h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        We are looking at it. Once it is approved, you pick your
                        number on this page. Keep calling as usual meanwhile.
                    </p>
                </div>
            </div>
            <form v-else class="grid gap-4" @submit.prevent="requestOwn">
                <p class="text-sm text-muted-foreground">
                    This is optional. You can set up your agent and make calls
                    without it.
                </p>
                <div class="grid gap-2">
                    <Label>Country of the number</Label>
                    <CountrySelect v-model="ask.country" />
                </div>
                <div class="grid gap-2">
                    <Label for="ask-business">Business name</Label>
                    <Input
                        id="ask-business"
                        v-model="ask.business"
                        placeholder="Your business or church name"
                        required
                    />
                </div>
                <div class="grid gap-2">
                    <Label for="ask-reason">What will you use it for?</Label>
                    <textarea
                        id="ask-reason"
                        v-model="ask.reason"
                        placeholder="e.g. Calling church members to check in on them"
                        rows="3"
                        maxlength="500"
                        required
                        class="rounded-xl border border-input bg-card px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    />
                </div>
                <p
                    v-for="(message, key) in ask.errors"
                    :key="key"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    {{ message }}
                </p>
                <Button
                    type="submit"
                    class="justify-self-start rounded-full"
                    :disabled="!canManage || ask.processing"
                    ><Send />Send request</Button
                >
            </form>
        </div>

        <div
            v-if="own && usingShared"
            class="flex flex-wrap items-center justify-between gap-4 surface p-5"
        >
            <div class="flex gap-3">
                <span
                    class="grid size-10 shrink-0 place-items-center rounded-xl bg-emerald-500/15 text-emerald-600 dark:text-emerald-300"
                    ><Phone class="size-5"
                /></span>
                <div>
                    <h2 class="font-semibold">You're ready to call</h2>
                    <p class="mt-1 max-w-xl text-sm text-muted-foreground">
                        There is nothing to set up. We pick the right line for
                        every call. Want a number that is only yours? Get one
                        and your calls will show it.
                    </p>
                </div>
            </div>
            <Button
                v-if="canManage && canGetOwn"
                class="rounded-full"
                @click="buyOpen = true"
                ><Search />Get your own number</Button
            >
        </div>

        <div v-if="setupRequested" class="flex gap-3 surface p-5">
            <span
                class="grid size-10 shrink-0 place-items-center rounded-xl bg-amber-500/15 text-amber-600 dark:text-amber-300"
                ><Clock class="size-5"
            /></span>
            <div>
                <h2 class="font-semibold">
                    Your {{ countryName(setupRequested) }} number is being set
                    up
                </h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    It will appear on this page when it is ready. Keep calling
                    as usual meanwhile.
                </p>
            </div>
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
            v-if="own && !numbers.length && !usingShared"
            title="No numbers yet"
            description="Get a number for your agent to call from."
        >
            <Button
                v-if="canManage && canGetOwn"
                class="rounded-full"
                @click="buyOpen = true"
                ><Search />Get a new number</Button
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
                <p
                    v-if="n.rent_overdue_since"
                    class="my-2 rounded-xl bg-amber-500/10 px-3 py-2 text-sm"
                >
                    This month's
                    {{ `$${(n.monthly_cost_cents / 100).toFixed(2)}` }} is not
                    paid, so calls use our shared lines for now.
                    <Link
                        :href="teamUrl('/calling/billing')"
                        class="font-medium text-primary underline"
                        >Add credit</Link
                    >
                </p>
                <p
                    v-else-if="n.rent_paid_until"
                    class="mb-1 text-xs text-muted-foreground"
                >
                    {{ `$${(n.monthly_cost_cents / 100).toFixed(2)}` }} a month,
                    next on
                    {{
                        new Date(n.rent_paid_until).toLocaleDateString(
                            undefined,
                            { day: 'numeric', month: 'short' },
                        )
                    }}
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

        <BuyNumberModal
            v-model:open="buyOpen"
            :carriers="carriers"
            :routing="routing"
            :setup-requested="setupRequested"
        />
    </div>
</template>
