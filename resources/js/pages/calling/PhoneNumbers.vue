<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import EmptyState from '@/components/calling/EmptyState.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import SelectField from '@/components/calling/SelectField.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTeamUrl } from '@/composables/useTeamUrl';
import type { PhoneNumber } from '@/types';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Phone Numbers', href: '#' }] },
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
const page = usePage();

const form = useForm({
    e164: '',
    label: '',
    telephony_provider: props.carriers[0]?.key ?? 'custom_sip',
});
const carrierOptions = computed(() =>
    props.carriers.map((c) => ({ value: c.key, label: c.label })),
);
const found = computed(
    () =>
        (page.props.flash?.numbers_found ?? []) as {
            e164: string;
            country: string;
            monthlyCostCents: number;
        }[],
);
const searchForm = useForm({ country: 'NG' });

const add = () =>
    form.post(teamUrl('/calling/numbers'), {
        preserveScroll: true,
        onSuccess: () => form.reset('e164', 'label'),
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
        { preserveScroll: true },
    );
const remove = (n: PhoneNumber) =>
    confirm(`Remove ${n.e164}?`) &&
    router.delete(teamUrl(`/calling/numbers/${n.id}`), {
        preserveScroll: true,
    });
</script>

<template>
    <Head title="Phone Numbers" />
    <div class="flex flex-1 flex-col gap-6 p-4">
        <PageHeader
            title="Phone Numbers"
            description="The numbers your agents call from. Use one we provide, or connect a number you already own."
        />

        <form
            class="grid gap-4 rounded-xl border bg-card p-5 md:grid-cols-3"
            @submit.prevent="add"
        >
            <div class="grid gap-2">
                <Label>Number you own</Label
                ><Input v-model="form.e164" placeholder="+2348012345678" />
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
            <div>
                <Button type="submit" :disabled="form.processing"
                    >Add number</Button
                >
            </div>
        </form>

        <div class="rounded-xl border bg-card p-5">
            <h2 class="font-medium">Get a new number</h2>
            <p class="mt-1 text-sm text-muted-foreground">
                Search available numbers. Nothing is bought until you confirm.
            </p>
            <form class="mt-3 flex items-end gap-2" @submit.prevent="search">
                <div class="grid gap-2">
                    <Label>Country code</Label
                    ><Input
                        v-model="searchForm.country"
                        class="w-24"
                        maxlength="2"
                    />
                </div>
                <Button type="submit" variant="outline">Search</Button>
            </form>
            <ul v-if="found.length" class="mt-3 divide-y">
                <li
                    v-for="n in found"
                    :key="n.e164"
                    class="flex items-center justify-between py-2 text-sm"
                >
                    <span
                        >{{ n.e164 }} ·
                        {{ (n.monthlyCostCents / 100).toFixed(2) }}/month</span
                    >
                    <Button size="sm" @click="buy(n)">Buy</Button>
                </li>
            </ul>
        </div>

        <EmptyState
            v-if="!numbers.length"
            title="No numbers yet"
            description="Add a number above to start calling."
        />
        <div v-else class="overflow-hidden rounded-xl border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left text-muted-foreground">
                    <tr>
                        <th class="p-3">Number</th>
                        <th class="p-3">Label</th>
                        <th class="p-3">Carrier</th>
                        <th class="p-3">Status</th>
                        <th class="p-3" />
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="n in numbers" :key="n.id" class="border-t">
                        <td class="p-3 font-medium">{{ n.e164 }}</td>
                        <td class="p-3">{{ n.label ?? '—' }}</td>
                        <td class="p-3">{{ n.telephony_provider }}</td>
                        <td class="p-3"><StatusBadge :status="n.status" /></td>
                        <td class="p-3 text-right">
                            <Button size="sm" variant="ghost" @click="remove(n)"
                                >Remove</Button
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
