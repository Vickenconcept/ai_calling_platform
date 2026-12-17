<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Check } from '@lucide/vue';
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
    workspace: string | null;
    last_seen: string;
};
const props = defineProps<{ failures: Failure[] }>();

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
            class="flex animate-rise flex-wrap items-start gap-3 surface p-4"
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
                    <template v-if="f.workspace">
                        · {{ f.workspace }}
                    </template>
                    · {{ f.location }}
                </p>
            </div>
            <Button size="sm" variant="outline" @click="fixed(f)"
                ><Check class="size-3.5" /> Fixed</Button
            >
        </article>
    </div>
</template>
