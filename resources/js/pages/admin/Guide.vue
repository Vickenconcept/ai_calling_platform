<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    ChevronLeft,
    ChevronRight,
    CircleAlert,
    CircleCheck,
    Rocket,
    Search,
    TriangleAlert,
} from '@lucide/vue';
import { computed, nextTick, onMounted, ref } from 'vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import SectionTabs from '@/components/calling/SectionTabs.vue';
import { Input } from '@/components/ui/input';
import { useCallingNav } from '@/composables/useCallingNav';

const { adminTabs } = useCallingNav();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Platform', href: '/admin/numbers' }] },
});

type Chapter = { id: string; title: string; html: string; text: string };
const props = defineProps<{
    chapters: Chapter[];
    checks: { label: string; ok: boolean; must: boolean; help: string }[];
}>();

const open = ref(props.chapters[0]?.id ?? '');
const search = ref('');
const page = ref<HTMLElement | null>(null);
const index = computed(() =>
    props.chapters.findIndex((c) => c.id === open.value),
);
const chapter = computed(() => props.chapters[index.value]);
const found = computed(() => {
    const words = search.value.toLowerCase().split(/\s+/).filter(Boolean);

    return props.chapters
        .map((c, i) => ({ ...c, number: i + 1 }))
        .filter((c) => words.every((w) => c.text.includes(w)));
});

const go = (id: string) => {
    open.value = id;
    history.replaceState(history.state, '', `#${id}`);
    void nextTick(() =>
        page.value?.scrollIntoView({ behavior: 'smooth', block: 'start' }),
    );
};
onMounted(() => {
    const id = window.location.hash.slice(1);

    if (props.chapters.some((c) => c.id === id)) {
        open.value = id;
    }
});

const left = computed(() => props.checks.filter((c) => !c.ok));
const blocking = computed(() => left.value.filter((c) => c.must).length);
const showAll = ref(false);
const shownChecks = computed(() => (showAll.value ? props.checks : left.value));
</script>

<template>
    <Head title="Guide" />
    <div class="flex flex-1 flex-col gap-6 p-4 sm:p-6">
        <PageHeader
            title="Platform"
            description="How the app works, from sign-up to billing, and what to do when something goes wrong."
        />
        <div><SectionTabs :tabs="adminTabs" /></div>

        <section class="grid gap-4 surface p-5" aria-label="Ready to go live">
            <div class="flex flex-wrap items-center gap-3">
                <span
                    class="grid size-10 shrink-0 place-items-center rounded-xl"
                    :class="
                        blocking
                            ? 'bg-amber-500/15 text-amber-600 dark:text-amber-300'
                            : 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-300'
                    "
                    ><Rocket class="size-5"
                /></span>
                <div class="min-w-0 flex-1">
                    <h2 class="font-semibold">
                        {{
                            blocking
                                ? `${blocking} ${blocking === 1 ? 'thing' : 'things'} to fix before going live`
                                : 'This server is ready for customers'
                        }}
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        Checked on this server just now.
                        {{ checks.length - left.length }} of
                        {{ checks.length }} are fine.
                    </p>
                </div>
                <button
                    type="button"
                    class="text-sm font-medium text-primary hover:underline"
                    @click="showAll = !showAll"
                >
                    {{ showAll ? 'Show only what is left' : 'Show all' }}
                </button>
            </div>
            <ul v-if="shownChecks.length" class="grid gap-2 lg:grid-cols-2">
                <li
                    v-for="c in shownChecks"
                    :key="c.label"
                    class="flex gap-3 rounded-xl border bg-background/60 px-4 py-3 text-sm"
                >
                    <CircleCheck
                        v-if="c.ok"
                        class="mt-0.5 size-4 shrink-0 text-emerald-600 dark:text-emerald-300"
                    />
                    <TriangleAlert
                        v-else-if="c.must"
                        class="mt-0.5 size-4 shrink-0 text-amber-600 dark:text-amber-300"
                    />
                    <CircleAlert
                        v-else
                        class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                    />
                    <span class="min-w-0">
                        <span class="font-medium">{{ c.label }}</span>
                        <span v-if="!c.ok" class="block text-muted-foreground"
                            >{{ c.must ? '' : 'Optional. ' }}{{ c.help }}</span
                        >
                    </span>
                </li>
            </ul>
        </section>

        <div
            ref="page"
            class="grid scroll-mt-20 items-start gap-6 lg:grid-cols-[17rem_minmax(0,1fr)]"
        >
            <aside class="grid gap-3 lg:sticky lg:top-20">
                <div class="relative">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        v-model="search"
                        class="pl-9"
                        placeholder="Search, like refund or trial"
                        aria-label="Search the guide"
                    />
                </div>
                <nav class="surface p-2" aria-label="Chapters">
                    <button
                        v-for="c in found"
                        :key="c.id"
                        type="button"
                        class="flex w-full items-center gap-3 rounded-xl px-3 py-2 text-left text-sm transition-colors"
                        :class="
                            c.id === open
                                ? 'bg-primary/10 font-medium text-primary'
                                : 'text-muted-foreground hover:bg-accent hover:text-foreground'
                        "
                        :aria-current="c.id === open ? 'page' : undefined"
                        @click="go(c.id)"
                    >
                        <span class="w-5 text-xs tabular-nums opacity-70">{{
                            c.number
                        }}</span>
                        {{ c.title }}
                    </button>
                    <p
                        v-if="!found.length"
                        class="px-3 py-2 text-sm text-muted-foreground"
                    >
                        Nothing about that. Try another word.
                    </p>
                </nav>
            </aside>

            <article
                v-if="chapter"
                :key="chapter.id"
                class="animate-rise surface p-6 sm:p-8"
            >
                <p class="text-sm text-muted-foreground">
                    {{ index + 1 }} of {{ chapters.length }}
                </p>
                <h1 class="mt-1 text-2xl font-semibold tracking-tight">
                    {{ chapter.title }}
                </h1>
                <!-- Written by us in docs/guide; raw HTML in those files is stripped on the server. -->
                <!-- eslint-disable-next-line vue/no-v-html -->
                <div class="guide mt-5" v-html="chapter.html" />
                <div
                    class="mt-10 flex justify-between gap-3 border-t pt-5 text-sm font-medium"
                >
                    <button
                        v-if="chapters[index - 1]"
                        type="button"
                        class="inline-flex items-center gap-1 text-primary"
                        @click="go(chapters[index - 1].id)"
                    >
                        <ChevronLeft class="size-4" />{{
                            chapters[index - 1].title
                        }}
                    </button>
                    <button
                        v-if="chapters[index + 1]"
                        type="button"
                        class="ml-auto inline-flex items-center gap-1 text-primary"
                        @click="go(chapters[index + 1].id)"
                    >
                        {{ chapters[index + 1].title
                        }}<ChevronRight class="size-4" />
                    </button>
                </div>
            </article>
        </div>
    </div>
</template>

<style scoped>
.guide {
    max-width: 46rem;
    line-height: 1.7;
}
.guide :deep(> * + *) {
    margin-top: 1rem;
}
.guide :deep(h2) {
    margin-top: 2rem;
    font-size: 1.125rem;
    font-weight: 600;
}
.guide :deep(ul),
.guide :deep(ol:not(.flow)) {
    display: grid;
    gap: 0.4rem;
    padding-left: 1.4rem;
}
.guide :deep(ul) {
    list-style: disc;
}
.guide :deep(ol:not(.flow)) {
    list-style: decimal;
}
.guide :deep(li::marker) {
    color: var(--color-primary);
}
.guide :deep(li:has(> input)) {
    margin-left: -1.4rem;
    list-style: none;
}
.guide :deep(table) {
    display: block;
    overflow-x: auto;
    font-size: 0.9rem;
}
.guide :deep(th),
.guide :deep(td) {
    border-bottom: 1px solid var(--color-border);
    padding: 0.6rem 1.25rem 0.6rem 0;
    text-align: left;
    vertical-align: top;
}
.guide :deep(th) {
    color: var(--color-muted-foreground);
    font-weight: 500;
}
.guide :deep(code) {
    border-radius: 0.375rem;
    background: var(--color-muted);
    padding: 0.1rem 0.4rem;
    font-size: 0.85em;
    overflow-wrap: anywhere;
}
.guide :deep(pre) {
    overflow-x: auto;
    border-radius: 0.75rem;
    background: var(--color-muted);
    padding: 1rem;
}
.guide :deep(pre code) {
    background: none;
    padding: 0;
    overflow-wrap: normal;
}
.guide :deep(.flow) {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem 1.75rem;
    padding: 0.25rem 0;
}
.guide :deep(.flow li) {
    position: relative;
    border: 1px solid color-mix(in oklab, var(--color-primary) 30%, transparent);
    border-radius: 9999px;
    background: color-mix(in oklab, var(--color-primary) 10%, transparent);
    padding: 0.3rem 0.9rem;
    font-size: 0.875rem;
    font-weight: 500;
}
.guide :deep(.flow li:not(:last-child)::after) {
    position: absolute;
    right: -1.4rem;
    color: var(--color-muted-foreground);
    content: '→';
}
</style>
