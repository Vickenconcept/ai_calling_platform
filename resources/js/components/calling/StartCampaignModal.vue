<script setup lang="ts">
import { Link, useForm, useHttp } from '@inertiajs/vue3';
import { Play } from '@lucide/vue';
import { onMounted, ref } from 'vue';
import AppModal from '@/components/calling/AppModal.vue';
import { Button } from '@/components/ui/button';
import { useTeamUrl } from '@/composables/useTeamUrl';

/** The last look before a draft starts calling: who, roughly what it costs, and that they agreed. */
const props = defineProps<{ campaign: { id: number; name: string } }>();
const open = defineModel<boolean>('open', { required: true });
const { teamUrl } = useTeamUrl();

type Estimate = {
    people: number;
    cost_cents: number;
    short_cents: number | null;
};
const estimate = ref<Estimate | null>(null);
const failed = ref(false);
const http = useHttp();
onMounted(async () => {
    try {
        estimate.value = (await http.get(
            teamUrl(`/calling/campaigns/${props.campaign.id}/estimate`),
        )) as Estimate;
    } catch {
        // Only for information: the server checks again on every call.
        failed.value = true;
    }
});
const money = (cents: number) => `$${(cents / 100).toFixed(2)}`;

const form = useForm({ agreed: false });
const start = () =>
    form.post(teamUrl(`/calling/campaigns/${props.campaign.id}/start`), {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
</script>

<template>
    <AppModal
        v-model:open="open"
        :title="`Start ${campaign.name}?`"
        description="Calls go out only in your calling hours. You can pause at any time."
    >
        <form id="start-campaign" class="grid gap-4" @submit.prevent="start">
            <dl
                v-if="estimate"
                class="grid grid-cols-2 gap-3 rounded-xl bg-muted/60 p-4"
            >
                <div>
                    <dt class="text-sm text-muted-foreground">
                        People to call
                    </dt>
                    <dd class="text-xl font-semibold tabular-nums">
                        {{ estimate.people.toLocaleString('en') }}
                    </dd>
                </div>
                <div>
                    <dt class="text-sm text-muted-foreground">
                        Call credit, about
                    </dt>
                    <dd class="text-xl font-semibold tabular-nums">
                        {{ money(estimate.cost_cents) }}
                    </dd>
                </div>
            </dl>
            <div
                v-else-if="!failed"
                class="h-20 animate-pulse rounded-xl bg-muted"
                aria-label="Working out the cost"
            />
            <p
                v-if="estimate?.short_cents"
                class="rounded-xl border border-amber-500/40 bg-amber-500/10 p-3 text-sm"
            >
                You may need about {{ money(estimate.short_cents) }} more credit
                to reach everyone. Calls wait when credit runs out.
                <Link
                    :href="teamUrl('/calling/billing')"
                    class="font-medium text-primary hover:underline"
                    >Open billing</Link
                >
            </p>
            <label class="flex cursor-pointer items-start gap-3 text-sm">
                <input
                    v-model="form.agreed"
                    type="checkbox"
                    class="mt-0.5 size-4 accent-primary"
                />
                <span
                    >Everyone in this campaign has agreed to be called. I follow
                    the
                    <a
                        href="/calling-rules"
                        target="_blank"
                        class="text-primary underline"
                        >calling rules</a
                    >.</span
                >
            </label>
            <p
                v-if="form.errors.agreed"
                role="alert"
                class="text-sm text-destructive"
            >
                {{ form.errors.agreed }}
            </p>
        </form>
        <template #footer>
            <Button variant="ghost" @click="open = false">Not yet</Button>
            <Button
                type="submit"
                form="start-campaign"
                class="rounded-full"
                :disabled="!form.agreed || form.processing"
                ><Play />Start calling</Button
            >
        </template>
    </AppModal>
</template>
