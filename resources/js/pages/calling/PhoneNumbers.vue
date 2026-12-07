<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Phone, Plus, Search, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import AppModal from '@/components/calling/AppModal.vue';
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
    carriers: {
        key: string;
        label: string;
        capabilities: {
            search: boolean;
            purchase: boolean;
            sip: boolean;
            countries: string[];
        };
    }[];
}>();
const { teamUrl } = useTeamUrl();
const { setupTabs } = useCallingNav();
const page = usePage();
const addOpen = ref(false);
const buyOpen = ref(false);

const { country: homeCountry, info } = useRegion();
const form = useForm({
    e164: '',
    label: '',
    telephony_provider: props.carriers[0]?.key ?? 'custom_sip',
});
const carrierOptions = computed(() =>
    props.carriers.map((c) => ({ value: c.key, label: c.label })),
);
const carrierLabel = (key: string) =>
    props.carriers.find((c) => c.key === key)?.label ?? key;
const found = computed(
    () =>
        (page.props.flash?.numbers_found ?? []) as {
            e164: string;
            country: string;
            monthlyCostCents: number;
        }[],
);
const searchForm = useForm({ country: homeCountry.value ?? 'US' });

const add = () =>
    form.post(teamUrl('/calling/numbers'), {
        preserveScroll: true,
        onSuccess: () => {
            addOpen.value = false;
            form.reset('e164', 'label');
        },
    });
const search = () =>
    searchForm.post(teamUrl('/calling/numbers/search'), {
        preserveScroll: true,
    });
const buy = (n: { e164: string; country: string; monthlyCostCents: number }) =>
    confirm(
        `Buy ${n.e164} for ${(n.monthlyCostCents / 100).toFixed(2)} per month? This is billed to you.`,
    ) &&
    router.post(
        teamUrl('/calling/numbers/purchase'),
        {
            e164: n.e164,
            country: n.country,
            monthly_cost_cents: n.monthlyCostCents,
            confirm_purchase: true,
        },
        { preserveScroll: true, onSuccess: () => (buyOpen.value = false) },
    );
const remove = (n: PhoneNumber) =>
    confirm(`Remove ${n.e164}?`) &&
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
                variant="outline"
                class="rounded-full"
                @click="buyOpen = true"
                ><Search />Get a new number</Button
            >
            <Button
                class="rounded-full shadow-lg shadow-primary/30"
                @click="addOpen = true"
                ><Plus />Add my number</Button
            >
        </PageHeader>
        <div><SectionTabs :tabs="setupTabs" /></div>

        <EmptyState
            v-if="!numbers.length"
            title="No numbers yet"
            description="Use a number you already own, or get a new one."
        >
            <Button class="rounded-full" @click="addOpen = true"
                ><Plus />Add my number</Button
            >
        </EmptyState>
        <div v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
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
                <div
                    class="flex items-center justify-between text-sm text-muted-foreground"
                >
                    <span
                        >{{ n.label ?? 'No label' }} ·
                        {{ carrierLabel(n.telephony_provider) }}</span
                    >
                    <Button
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
            v-model:open="addOpen"
            title="Add a number you own"
            description="No money is spent."
        >
            <form id="number-form" class="grid gap-4" @submit.prevent="add">
                <div class="grid gap-2">
                    <Label>Phone number</Label
                    ><Input
                        v-model="form.e164"
                        :placeholder="`+${info?.dial ?? '1'} …`"
                    />
                </div>
                <div class="grid gap-2">
                    <Label>Label</Label
                    ><Input v-model="form.label" placeholder="Sales line" />
                </div>
                <div class="grid gap-2">
                    <Label>Carrier</Label
                    ><SelectField
                        v-model="form.telephony_provider"
                        :options="carrierOptions"
                    />
                </div>
            </form>
            <template #footer>
                <Button variant="ghost" @click="addOpen = false">Cancel</Button>
                <Button
                    type="submit"
                    form="number-form"
                    :disabled="form.processing"
                    class="rounded-full"
                    >Add number</Button
                >
            </template>
        </AppModal>

        <AppModal
            v-model:open="buyOpen"
            title="Get a new number"
            description="Search first. Nothing is bought until you confirm."
        >
            <form class="flex items-end gap-2" @submit.prevent="search">
                <div class="grid gap-2">
                    <Label>Country</Label
                    ><CountrySelect v-model="searchForm.country" class="w-56" />
                </div>
                <Button
                    type="submit"
                    :disabled="searchForm.processing"
                    class="rounded-full"
                    ><Search />Search</Button
                >
            </form>
            <ul v-if="found.length" class="mt-4 space-y-2">
                <li
                    v-for="(n, i) in found"
                    :key="n.e164"
                    class="flex animate-rise items-center justify-between rounded-xl border p-3 text-sm"
                    :style="{ '--i': i }"
                >
                    <span class="tabular-nums"
                        >{{ n.e164 }}
                        <span class="text-muted-foreground"
                            >·
                            {{
                                (n.monthlyCostCents / 100).toFixed(2)
                            }}/month</span
                        ></span
                    >
                    <Button size="sm" class="rounded-full" @click="buy(n)"
                        >Buy</Button
                    >
                </li>
            </ul>
        </AppModal>
    </div>
</template>
