<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Gift, Info, X } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import { useTeamUrl } from '@/composables/useTeamUrl';

const props = defineProps<{
    trial: {
        active: boolean;
        days_left: number;
        minutes_used: number;
        minutes_limit: number;
    } | null;
    sharedNumber: string | null;
}>();
const page = usePage();
const { teamUrl } = useTeamUrl();

// Read once, then out of the way: remembered in this browser only.
const KEY = 'shared-number-notice-read';
const read = ref(true);
onMounted(() => (read.value = localStorage.getItem(KEY) === '1'));
const dismiss = () => {
    localStorage.setItem(KEY, '1');
    read.value = true;
};
const trialText = computed(() => {
    const t = props.trial!;
    const days = `${t.days_left} ${t.days_left === 1 ? 'day' : 'days'} left`;

    return t.minutes_limit
        ? `${days} · ${t.minutes_used} of ${t.minutes_limit} free minutes used`
        : days;
});
</script>

<template>
    <div v-if="trial || (sharedNumber && !read)" class="grid gap-3">
        <div
            v-if="trial"
            class="flex animate-rise items-center gap-3 surface p-4"
        >
            <span
                class="grid size-10 shrink-0 place-items-center rounded-xl"
                :class="
                    trial.active
                        ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-300'
                        : 'bg-amber-500/15 text-amber-600 dark:text-amber-300'
                "
                ><Gift class="size-5"
            /></span>
            <div class="min-w-0">
                <p class="font-semibold">
                    {{
                        trial.active
                            ? 'Free trial'
                            : 'Your free trial has ended'
                    }}
                </p>
                <p class="text-sm text-muted-foreground">
                    {{
                        trial.active
                            ? trialText
                            : 'Ask us to add credit to keep calling.'
                    }}
                </p>
            </div>
        </div>

        <div
            v-if="sharedNumber && !read"
            class="relative flex animate-rise items-start gap-3 surface p-4 pr-10"
        >
            <span
                class="grid size-10 shrink-0 place-items-center rounded-xl bg-sky-500/15 text-sky-600 dark:text-sky-300"
                ><Info class="size-5"
            /></span>
            <div class="min-w-0">
                <p class="font-semibold">You call from a shared number</p>
                <p class="text-sm text-muted-foreground">
                    Your calls go out from
                    <span class="font-medium text-foreground tabular-nums">{{
                        sharedNumber
                    }}</span>. Other accounts use it too, so it can be busy at
                    times.
                    <Link
                        v-if="!page.props.auth.ownNumbers"
                        :href="teamUrl('/calling/numbers')"
                        class="font-medium text-primary underline underline-offset-4"
                        >Request your own number</Link
                    >
                </p>
            </div>
            <button
                type="button"
                class="absolute top-3 right-3 text-muted-foreground hover:text-foreground"
                aria-label="Dismiss"
                @click="dismiss"
            >
                <X class="size-4" />
            </button>
        </div>
    </div>
</template>
