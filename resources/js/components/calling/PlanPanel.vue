<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { CreditCard, LoaderCircle, Lock } from '@lucide/vue';
import { computed, ref } from 'vue';
import AppModal from '@/components/calling/AppModal.vue';
import PlanCard from '@/components/calling/PlanCard.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useTeamUrl } from '@/composables/useTeamUrl';
import { dollars } from '@/lib/plans';
import type { PlanOffer } from '@/lib/plans';

export type CurrentPlan = {
    plan: PlanOffer;
    price_cents: number;
    credit_cents: number;
    past_due: boolean;
    ends_at: string;
    cancelled: boolean;
    next: { id: number; name: string; price_cents: number } | null;
    card: { last4: string | null; brand: string | null } | null;
};
type Gateway = {
    key: string;
    label: string;
    currency: string;
    per_usd: number;
};

/** The workspace's plan, and the plans it can move to. */
const props = defineProps<{
    plans: PlanOffer[];
    current: CurrentPlan | null;
    gateways: Gateway[];
    canManage: boolean;
    graceDays: number;
    supportEmail: string | null;
}>();
const { teamUrl } = useTeamUrl();
const url = teamUrl('/calling/billing/plan');
const day = (iso: string) =>
    new Date(iso).toLocaleDateString(undefined, {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });

const status = computed(() => {
    const now = props.current;

    if (!now) {
        return '';
    }

    if (now.past_due) {
        return `Payment is due. Pay within ${props.graceDays} days of ${day(now.ends_at)} to keep your plan.`;
    }

    if (now.cancelled) {
        return `Works until ${day(now.ends_at)}, then stops.`;
    }

    const next = now.next ?? { name: '', price_cents: now.price_cents };
    const move = now.next ? `You move to ${next.name}` : 'Renews';

    return now.card
        ? `${move} on ${day(now.ends_at)} for ${dollars(next.price_cents)}${now.card.last4 ? `, card ending ${now.card.last4}` : ''}.`
        : `Paid until ${day(now.ends_at)}. No card is saved, so it does not renew by itself.`;
});

const chosen = ref<PlanOffer | null>(null);
const open = ref(false);
const form = useForm({
    plan_id: 0,
    gateway: props.gateways[0]?.key ?? '',
});
const same = computed(() => chosen.value?.id === props.current?.plan.id);
// Nothing is paid now: the change waits for the month already paid.
const waits = computed(
    () =>
        !!props.current &&
        !props.current.past_due &&
        !same.value &&
        (chosen.value?.price_cents ?? 0) <= props.current.price_cents,
);
const stays = computed(
    () =>
        same.value &&
        !props.current?.past_due &&
        !!(props.current?.next || props.current?.cancelled),
);
const price = computed(() =>
    same.value
        ? (props.current?.price_cents ?? 0)
        : (chosen.value?.price_cents ?? 0),
);
const gateway = computed(() =>
    props.gateways.find((g) => g.key === form.gateway),
);
const charge = computed(() =>
    gateway.value
        ? new Intl.NumberFormat(undefined, {
              style: 'currency',
              currency: gateway.value.currency,
          }).format((price.value / 100) * gateway.value.per_usd)
        : '',
);
const choose = (plan: PlanOffer) => {
    chosen.value = plan;
    form.plan_id = plan.id;
    form.clearErrors();
    open.value = true;
};
const go = () =>
    form.post(url, {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
const stopping = ref(false);
const stop = () =>
    router.delete(url, {
        preserveScroll: true,
        onFinish: () => (stopping.value = false),
    });
const label = (plan: PlanOffer) => {
    const now = props.current;

    if (!now) {
        return `Choose ${plan.name}`;
    }

    return plan.price_cents > now.price_cents || now.past_due
        ? `Upgrade to ${plan.name}`
        : `Move to ${plan.name}`;
};
const error = computed(() => (form.errors as Record<string, string>).plan);
</script>

<template>
    <div class="grid gap-6">
        <div
            v-if="current"
            class="flex flex-wrap items-center gap-4 surface p-5"
        >
            <span
                class="grid size-11 shrink-0 place-items-center rounded-xl bg-primary/10 text-primary"
                ><CreditCard class="size-5"
            /></span>
            <div class="mr-auto min-w-0">
                <h2 class="flex flex-wrap items-center gap-2 font-semibold">
                    {{ current.plan.name }} plan
                    <StatusBadge
                        :status="
                            current.past_due
                                ? 'action_needed'
                                : current.cancelled
                                  ? 'paused'
                                  : 'active'
                        "
                        :label="
                            current.past_due
                                ? 'Payment due'
                                : current.cancelled
                                  ? 'Ending'
                                  : 'Active'
                        "
                    />
                </h2>
                <p class="mt-1 text-sm text-muted-foreground">{{ status }}</p>
            </div>
            <template v-if="canManage">
                <Button
                    v-if="
                        current.past_due ||
                        current.cancelled ||
                        current.next ||
                        !current.card
                    "
                    class="rounded-full"
                    :disabled="
                        !gateways.length &&
                        (current.past_due ||
                            !(current.cancelled || current.next))
                    "
                    @click="choose(current.plan)"
                    >{{
                        current.past_due
                            ? 'Pay now'
                            : current.cancelled || current.next
                              ? `Keep ${current.plan.name}`
                              : 'Pay for another month'
                    }}</Button
                >
                <Button
                    v-if="!current.cancelled"
                    variant="outline"
                    class="rounded-full"
                    @click="stopping = true"
                    >Stop plan</Button
                >
            </template>
        </div>

        <section v-if="plans.length">
            <h2 class="text-lg font-semibold">
                {{ current ? 'Change plan' : 'Choose a plan' }}
            </h2>
            <p class="mt-1 mb-4 text-sm text-muted-foreground">
                Every plan comes with call credit each month. Run out early and
                you can add more on top.
                <template v-if="!canManage"
                    >Only the owner or an admin of this workspace can choose
                    one.</template
                >
                <template v-else-if="!gateways.length">
                    Paying by card is not switched on yet.
                    <template v-if="supportEmail"
                        >Write to
                        <a
                            :href="`mailto:${supportEmail}?subject=Choose a plan`"
                            class="font-medium text-primary underline underline-offset-4"
                            >{{ supportEmail }}</a
                        >
                        and we set it up for you.</template
                    ><template v-else
                        >Ask us and we set it up for you.</template
                    >
                </template>
            </p>
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                <PlanCard
                    v-for="p in plans"
                    :key="p.id"
                    :plan="p"
                    :current="p.id === current?.plan.id"
                >
                    <p
                        v-if="p.id === current?.next?.id"
                        class="py-2 text-center text-sm text-muted-foreground"
                    >
                        Starts {{ day(current.ends_at) }}
                    </p>
                    <Button
                        v-else-if="canManage && p.id !== current?.plan.id"
                        class="w-full rounded-full"
                        :variant="p.highlighted ? 'default' : 'outline'"
                        :disabled="!gateways.length"
                        @click="choose(p)"
                        >{{ label(p) }}</Button
                    >
                </PlanCard>
            </div>
        </section>

        <AppModal
            v-model:open="open"
            :title="
                stays
                    ? `Keep ${chosen?.name}`
                    : waits
                      ? `Move to ${chosen?.name}`
                      : `${chosen?.name} plan`
            "
        >
            <div v-if="chosen" class="grid gap-3 text-sm">
                <p v-if="stays">
                    Your plan goes on as before after
                    {{ day(current!.ends_at) }}. Nothing is charged now.
                </p>
                <p v-else-if="waits">
                    You keep {{ current!.plan.name }} until
                    {{ day(current!.ends_at) }}, then pay {{ dollars(price) }} a
                    month. Nothing is charged now.
                </p>
                <template v-else>
                    <p>
                        You pay <strong>{{ charge }}</strong> ({{
                            dollars(price)
                        }}) now.
                        <template v-if="current && !same && !current.past_due"
                            >The new plan starts today and the credit you have
                            left stays.</template
                        >
                    </p>
                    <p class="text-muted-foreground">
                        If you pay by card, it is charged {{ dollars(price) }}
                        every month until you stop the plan here. If you pay by
                        transfer, we email you before the month ends.
                    </p>
                    <p v-if="!chosen.rollover" class="text-muted-foreground">
                        Plan credit you do not use ends with the month. Extra
                        credit you buy does not.
                    </p>
                    <div
                        v-if="gateways.length > 1"
                        class="flex flex-wrap gap-4"
                    >
                        <label
                            v-for="g in gateways"
                            :key="g.key"
                            class="flex items-center gap-2"
                        >
                            <input
                                v-model="form.gateway"
                                type="radio"
                                :value="g.key"
                                class="accent-primary"
                            />
                            {{ g.label }}
                        </label>
                    </div>
                    <p
                        class="flex items-center gap-1.5 text-xs text-muted-foreground"
                    >
                        <Lock class="size-3.5" /> You enter card details on
                        {{ gateway?.label }}, not here.
                    </p>
                </template>
                <p v-if="error" role="alert" class="text-destructive">
                    {{ error }}
                </p>
            </div>
            <template #footer>
                <Button variant="ghost" @click="open = false">Cancel</Button>
                <Button :disabled="form.processing" @click="go"
                    ><LoaderCircle
                        v-if="form.processing"
                        class="size-4 animate-spin"
                    />{{
                        stays || waits
                            ? 'Confirm'
                            : `Pay with ${gateway?.label}`
                    }}</Button
                >
            </template>
        </AppModal>

        <AppModal v-model:open="stopping" title="Stop your plan?">
            <p v-if="current" class="text-sm">
                <template v-if="current.past_due"
                    >Your plan ends now and what is left of its credit
                    goes.</template
                >
                <template v-else
                    >It works until {{ day(current.ends_at) }} and your card is
                    not charged again.</template
                >
                Extra credit you bought stays.
            </p>
            <template #footer>
                <Button variant="ghost" @click="stopping = false"
                    >Keep plan</Button
                >
                <Button variant="destructive" @click="stop">Stop plan</Button>
            </template>
        </AppModal>
    </div>
</template>
