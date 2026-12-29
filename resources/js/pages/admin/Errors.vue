<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Check, ChevronDown, Lightbulb, TriangleAlert } from '@lucide/vue';
import { computed, ref } from 'vue';
import EmptyState from '@/components/calling/EmptyState.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import SectionTabs from '@/components/calling/SectionTabs.vue';
import { Button } from '@/components/ui/button';
import { useCallingNav } from '@/composables/useCallingNav';

const { adminTabs } = useCallingNav();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Platform', href: '/admin/numbers' }] },
});

type Failure = {
    id: number;
    part: string;
    message: string;
    location: string;
    times: number;
    last_seen: string;
    advice: string | null;
    hits: {
        id: number;
        action: string;
        subject: string | null;
        workspace: string | null;
        person: string | null;
        email: string | null;
        user_id: number | null;
        message: string;
        when: string | null;
    }[];
};
const props = defineProps<{
    failures: Failure[];
    background: { running: boolean; last_run: string | null };
}>();
const opened = ref<number | null>(null);

const part = ref<string | null>(null);
const parts = computed(() => {
    const counts: Record<string, number> = {};

    for (const f of props.failures) {
        counts[f.part] = (counts[f.part] ?? 0) + 1;
    }

    return Object.entries(counts);
});
const shown = computed(() =>
    props.failures.filter((f) => !part.value || f.part === part.value),
);
const fixed = (f: Failure) =>
    router.put(
        `/admin/errors/${f.id}`,
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                if (!shown.value.length) {
                    part.value = null;
                }
            },
        },
    );
</script>

<template>
    <Head title="Errors" />
    <div class="flex flex-1 flex-col gap-6 p-4 sm:p-6">
        <PageHeader
            title="Platform"
            description="What is failing, by part of the app. A fixed one comes back if it happens again."
        />
        <div><SectionTabs :tabs="adminTabs" /></div>

        <div
            v-if="!background.running"
            role="alert"
            class="flex gap-3 rounded-2xl border border-amber-500/40 bg-amber-500/10 p-4"
        >
            <TriangleAlert
                class="mt-0.5 size-5 shrink-0 text-amber-600 dark:text-amber-300"
            />
            <div class="text-sm">
                <p class="font-semibold">Background work is not running</p>
                <p class="text-muted-foreground">
                    Campaigns, billing and reports wait until the queue worker
                    and the scheduler run again.
                    {{
                        background.last_run
                            ? `They last ran ${background.last_run}.`
                            : 'They have not run on this server yet.'
                    }}
                </p>
            </div>
        </div>

        <EmptyState
            v-if="!failures.length"
            title="Nothing is failing"
            description="Failures from services and parts of the app appear here."
        />

        <div v-else class="flex flex-wrap gap-2">
            <button
                v-for="[name, count] in parts"
                :key="name"
                type="button"
                class="surface px-4 py-3 text-left"
                :class="{ 'ring-2 ring-primary': part === name }"
                :aria-pressed="part === name"
                @click="part = part === name ? null : name"
            >
                <span class="block text-2xl font-bold">{{ count }}</span>
                <span class="text-sm text-muted-foreground">{{ name }}</span>
            </button>
        </div>

        <article
            v-for="f in shown"
            :key="f.id"
            class="flex animate-rise flex-wrap items-start gap-3 surface p-5"
        >
            <div class="min-w-0 flex-1">
                <p class="text-xs font-semibold text-primary uppercase">
                    {{ f.part }}
                </p>
                <p class="font-medium break-words">{{ f.message }}</p>
                <p class="mt-1 text-xs break-all text-muted-foreground">
                    {{ f.times }}
                    {{ f.times === 1 ? 'time' : 'times' }} · last
                    {{ f.last_seen }}
                    · {{ f.location }}
                </p>
                <p
                    v-if="f.advice"
                    class="mt-3 flex gap-2 rounded-xl bg-primary/5 px-3 py-2 text-sm"
                >
                    <Lightbulb class="mt-0.5 size-4 shrink-0 text-primary" />
                    {{ f.advice }}
                </p>
                <template v-if="f.hits.length">
                    <ul class="mt-3 grid gap-2">
                        <li
                            v-for="h in opened === f.id
                                ? f.hits
                                : f.hits.slice(0, 1)"
                            :key="h.id"
                            class="grid gap-0.5 rounded-xl border bg-background/60 px-3 py-2 text-sm"
                        >
                            <p>
                                <span class="font-medium">{{ h.action }}</span>
                                <span
                                    v-if="h.subject"
                                    class="text-muted-foreground"
                                >
                                    · {{ h.subject }}</span
                                >
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ h.workspace ?? 'No workspace' }}
                                <template v-if="h.user_id">
                                    ·
                                    <Link
                                        :href="`/admin/users/${h.user_id}`"
                                        class="font-medium text-primary hover:underline"
                                        >{{ h.person }}</Link
                                    >
                                    ({{ h.email }})
                                </template>
                                · {{ h.when }}
                            </p>
                            <p
                                v-if="h.message !== f.message"
                                class="text-xs break-words text-muted-foreground"
                            >
                                {{ h.message }}
                            </p>
                        </li>
                    </ul>
                    <button
                        v-if="f.hits.length > 1"
                        type="button"
                        class="mt-2 inline-flex items-center gap-1 text-xs font-medium text-primary"
                        :aria-expanded="opened === f.id"
                        @click="opened = opened === f.id ? null : f.id"
                    >
                        <ChevronDown
                            class="size-3.5 transition-transform"
                            :class="{ 'rotate-180': opened === f.id }"
                        />
                        {{
                            opened === f.id
                                ? 'Show less'
                                : `Show the last ${f.hits.length} times`
                        }}
                    </button>
                </template>
            </div>
            <Button size="sm" variant="outline" @click="fixed(f)"
                ><Check class="size-3.5" /> Fixed</Button
            >
        </article>
    </div>
</template>
