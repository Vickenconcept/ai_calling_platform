<script lang="ts">
export type Carrier = {
    key: string;
    label: string | null;
    ready: boolean;
    capabilities: { search: boolean };
};
</script>

<script setup lang="ts">
import { router, useForm, usePage } from '@inertiajs/vue3';
import { Phone, Send } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import AppModal from '@/components/calling/AppModal.vue';
import CountrySelect from '@/components/calling/CountrySelect.vue';
import NumberSearchLoader from '@/components/calling/NumberSearchLoader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useRegion } from '@/composables/useRegion';
import { useTeamUrl } from '@/composables/useTeamUrl';

type Offer = {
    e164: string;
    monthlyCostCents: number;
    setupCostCents: number;
};

const props = defineProps<{
    carriers: Carrier[];
    routing: { default: string[]; countries: Record<string, string[]> };
    /** Admin only: everyone calls from the number once bought. */
    share?: boolean;
    /** The country a number was already asked for, while the team sets it up. */
    setupRequested?: string | null;
}>();
const open = defineModel<boolean>('open', { required: true });
const { teamUrl } = useTeamUrl();
const page = usePage();
const isAdmin = computed(() => page.props.auth.isAdmin);
const { country: homeCountry, countryName } = useRegion();

const result = computed(
    () =>
        page.props.flash?.number_search as
            | {
                  provider: string;
                  country: string;
                  offers: Offer[];
                  document_types: string[];
              }
            | null
            | undefined,
);
const searchForm = useForm({
    country: homeCountry.value ?? 'US',
    telephony_provider: '',
});

// Which providers can supply a number depends on the country wanted. Only ones that work are shown.
const suppliers = computed(() =>
    (props.routing.countries[searchForm.country] ?? props.routing.default)
        .map((key) => props.carriers.find((c) => c.key === key))
        .filter((c): c is Carrier => !!c && c.ready && c.capabilities.search),
);
watch(
    suppliers,
    (list) => {
        if (!list.some((c) => c.key === searchForm.telephony_provider)) {
            searchForm.telephony_provider = list[0]?.key ?? '';
        }
    },
    { immediate: true },
);
// Results belong to the country and provider they were searched with.
const shown = computed(() =>
    result.value?.country === searchForm.country &&
    result.value.provider === searchForm.telephony_provider
        ? result.value
        : null,
);

// Nothing to buy: no carrier sells there, or the search came back empty.
const nothingToBuy = computed(
    () =>
        !suppliers.value.length ||
        (!searchForm.processing &&
            !!shown.value &&
            !shown.value.offers.length &&
            !shown.value.document_types.length),
);
// Where numbers cannot be bought online, the team sets one up and the workspace asks for it.
const ask = useForm({ country: '', business: '', reason: '' });
const requestSetup = () => {
    ask.country = searchForm.country;
    ask.post(teamUrl('/calling/numbers/request-setup'), {
        preserveScroll: true,
        onSuccess: () => ask.reset(),
    });
};
const search = () =>
    searchForm.post(teamUrl('/calling/numbers/search'), {
        preserveScroll: true,
    });
// The list appears by itself: opening the window or changing country is the search.
watch(
    [open, () => searchForm.country, () => searchForm.telephony_provider],
    () => {
        if (open.value && searchForm.telephony_provider && !shown.value) {
            search();
        }
    },
);
const money = (cents: number) => `$${(cents / 100).toFixed(2)}`;
// Buying takes a while too: the chosen row shows it, and the others wait.
const buying = ref<string | null>(null);
const buy = (n: Offer) =>
    confirm(
        `Buy ${n.e164}? ${money(n.monthlyCostCents + n.setupCostCents)} now, then ${money(n.monthlyCostCents)} per month.`,
    ) &&
    router.post(
        teamUrl('/calling/numbers/purchase'),
        {
            e164: n.e164,
            telephony_provider: searchForm.telephony_provider,
            confirm_purchase: true,
            share: props.share,
        },
        {
            preserveScroll: true,
            onStart: () => (buying.value = n.e164),
            onSuccess: () => (open.value = false),
            onFinish: () => (buying.value = null),
        },
    );
const verify = (type: string) =>
    router.post(teamUrl('/calling/numbers/verify'), {
        country: searchForm.country,
        telephony_provider: searchForm.telephony_provider,
        number_type: type,
    });
</script>

<template>
    <AppModal
        v-model:open="open"
        title="Get a new number"
        description="Choose the country. Nothing is bought until you confirm."
    >
        <form class="grid gap-4" @submit.prevent="search">
            <div class="grid gap-2">
                <Label>Country</Label
                ><CountrySelect v-model="searchForm.country" />
            </div>
            <div
                v-if="isAdmin && suppliers.length > 1"
                class="flex flex-wrap gap-2"
            >
                <Button
                    v-for="c in suppliers"
                    :key="c.key"
                    type="button"
                    size="sm"
                    class="rounded-full"
                    :variant="
                        searchForm.telephony_provider === c.key
                            ? 'default'
                            : 'outline'
                    "
                    @click="searchForm.telephony_provider = c.key"
                    >{{ c.label }}</Button
                >
            </div>
            <p
                v-else-if="isAdmin && suppliers[0]?.label"
                class="text-sm text-muted-foreground"
            >
                From {{ suppliers[0].label }}
            </p>
        </form>

        <p
            v-if="nothingToBuy && share"
            class="mt-4 text-sm text-muted-foreground"
        >
            Numbers for this country are not sold online. Get one from the
            carrier, then use "Add a number you already have".
        </p>
        <div
            v-else-if="nothingToBuy"
            class="mt-4 grid gap-3 rounded-xl border bg-muted/40 p-4"
        >
            <template v-if="setupRequested === searchForm.country">
                <p class="font-medium">Request sent</p>
                <p class="text-sm text-muted-foreground">
                    We will set up your {{ countryName(searchForm.country) }}
                    number and it will appear on this page. Keep calling as
                    usual meanwhile.
                </p>
            </template>
            <form v-else class="grid gap-3" @submit.prevent="requestSetup">
                <p class="font-medium">
                    We set up {{ countryName(searchForm.country) }} numbers for
                    you
                </p>
                <p class="text-sm text-muted-foreground">
                    These are not bought online. Tell us what you need and we
                    will add the number to your account.
                </p>
                <Input
                    v-model="ask.business"
                    placeholder="Your business or church name"
                    required
                    aria-label="Business name"
                />
                <textarea
                    v-model="ask.reason"
                    rows="2"
                    maxlength="500"
                    required
                    placeholder="What will you use it for? e.g. Calling members to check in on them"
                    aria-label="What will you use it for"
                    class="rounded-xl border border-input bg-card px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                />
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
                    :disabled="ask.processing"
                    ><Send />Send request</Button
                >
            </form>
        </div>

        <NumberSearchLoader
            v-if="searchForm.processing && suppliers.length"
            :key="searchForm.country"
            :country="countryName(searchForm.country)"
        />

        <p
            v-if="page.props.flash?.error && !searchForm.processing"
            class="mt-3 text-sm text-rose-600 dark:text-rose-300"
        >
            {{ page.props.flash.error }}
        </p>
        <div
            v-if="shown?.document_types.length && !searchForm.processing"
            class="mt-4 space-y-2"
        >
            <p class="text-sm text-muted-foreground">
                This country asks for identity documents before it gives out a
                number.
            </p>
            <Button
                v-for="type in shown.document_types"
                :key="type"
                variant="outline"
                class="mr-2 rounded-full"
                @click="verify(type)"
                >Start identity check ({{ type }})</Button
            >
        </div>
        <ul
            v-if="shown?.offers.length && !searchForm.processing"
            class="mt-4 space-y-2"
        >
            <li
                v-for="(n, i) in shown.offers"
                :key="n.e164"
                class="flex animate-rise items-center justify-between rounded-xl border bg-muted/50 p-3 text-sm"
                :style="{ '--i': i }"
            >
                <span class="flex min-w-0 items-center gap-3">
                    <span
                        class="grid size-8 shrink-0 place-items-center rounded-full bg-primary/10 text-primary"
                        ><Phone class="size-4"
                    /></span>
                    <span class="min-w-0">
                        <span class="block font-medium tabular-nums">{{
                            n.e164
                        }}</span>
                        <span class="block text-xs text-muted-foreground"
                            >{{ money(n.monthlyCostCents) }}/month<template
                                v-if="n.setupCostCents"
                            >
                                + {{ money(n.setupCostCents) }} setup</template
                            ></span
                        >
                    </span>
                </span>
                <Button
                    size="sm"
                    class="rounded-full"
                    :disabled="buying !== null"
                    @click="buy(n)"
                    ><Spinner v-if="buying === n.e164" />{{
                        buying === n.e164 ? 'Buying…' : 'Buy'
                    }}</Button
                >
            </li>
        </ul>
    </AppModal>
</template>
