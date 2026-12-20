<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { RotateCcw, Send, Sparkles, Trash2 } from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';

type Message = {
    id: number;
    role: string;
    content: string;
    citations: number[];
    workspace: number | null;
    at: string | null;
};

const props = defineProps<{
    messages: Message[];
    available: boolean;
    workspace: number | null;
    workspaceName: string | null;
}>();
const open = defineModel<boolean>('open', { required: true });

const question = ref('');
const pending = ref('');
const error = ref('');
const list = ref<HTMLElement | null>(null);
const scope = computed(() => props.workspaceName ?? 'all workspaces');
// What was said about another workspace stays out of sight, as the assistant does not see it either.
const shown = computed(() =>
    props.messages.filter((m) => m.workspace === props.workspace),
);
const ideas = computed(() => [
    props.workspace
        ? 'Is anything odd in how this workspace uses calls?'
        : 'Is anything odd in how calls are being used?',
    'Who is calling the same number again and again?',
    'Were any people called after asking to stop?',
    'Which workspaces use the most minutes?',
]);

const bottom = () =>
    nextTick(() => list.value?.scrollTo({ top: list.value.scrollHeight }));
watch(open, (isOpen) => isOpen && bottom());
watch(() => shown.value.length, bottom);

const ask = (text: string) => {
    const asked = text.trim();

    if (!asked || pending.value || !props.available) {
        return;
    }

    pending.value = asked;
    question.value = '';
    error.value = '';
    bottom();
    router.post(
        '/admin/calls/chat',
        { question: asked, workspace: props.workspace },
        {
            preserveScroll: true,
            preserveState: true,
            onError: (errors) => {
                error.value = errors.question ?? 'Something went wrong.';
                question.value = asked;
            },
            onFinish: () => (pending.value = ''),
        },
    );
};
const clear = () =>
    router.delete('/admin/calls/chat', {
        preserveScroll: true,
        preserveState: true,
    });

// A short line that changes while the answer is being worked out, so waiting feels alive.
const steps = [
    'Finding the calls',
    'Reading what was said',
    'Checking for anything odd',
    'Putting the answer together',
];
const step = ref(0);
let stepTimer: ReturnType<typeof setInterval> | undefined;
watch(pending, (now) => {
    clearInterval(stepTimer);
    step.value = 0;

    if (now) {
        stepTimer = setInterval(
            () => (step.value = Math.min(step.value + 1, steps.length - 1)),
            3500,
        );
    }
});

const time = (iso: string | null) =>
    iso
        ? new Date(iso).toLocaleTimeString([], {
              hour: 'numeric',
              minute: '2-digit',
          })
        : '';
const day = (iso: string | null) => {
    if (!iso) {
        return '';
    }

    const date = new Date(iso);
    const today = new Date();
    const yesterday = new Date(Date.now() - 86_400_000);

    return date.toDateString() === today.toDateString()
        ? 'Today'
        : date.toDateString() === yesterday.toDateString()
          ? 'Yesterday'
          : date.toLocaleDateString([], { month: 'short', day: 'numeric' });
};
// A day label appears above the first message of each day.
const rows = computed(() =>
    shown.value.map((m, i) => ({
        ...m,
        label:
            day(m.at) !== day(shown.value[i - 1]?.at ?? null) ? day(m.at) : '',
    })),
);

// The newest answer types itself out once; older ones are simply there.
const typing = ref<{ id: number; chars: number } | null>(null);
let typeTimer: ReturnType<typeof setInterval> | undefined;
let known = new Set(props.messages.map((m) => m.id));
watch(
    () => props.messages.map((m) => m.id).join(','),
    () => {
        const fresh = props.messages.find(
            (m) => m.role === 'assistant' && !known.has(m.id),
        );
        known = new Set(props.messages.map((m) => m.id));

        if (!fresh || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return;
        }

        clearInterval(typeTimer);
        typing.value = { id: fresh.id, chars: 0 };
        const step = Math.max(3, Math.ceil(fresh.content.length / 90));
        typeTimer = setInterval(() => {
            if (!typing.value) {
                return;
            }

            typing.value.chars += step;
            bottom();

            if (typing.value.chars >= fresh.content.length) {
                typing.value = null;
                clearInterval(typeTimer);
            }
        }, 22);
    },
);
onBeforeUnmount(() => {
    clearInterval(stepTimer);
    clearInterval(typeTimer);
});
const content = (m: Message) =>
    typing.value?.id === m.id ? m.content.slice(0, typing.value.chars) : m.content;
const retry = () => {
    const last = [...shown.value].reverse().find((m) => m.role === 'user');

    if (last) {
        ask(last.content);
    }
};
const parts = (content: string) =>
    content
        .split(/(\[call \d+\])/)
        .map((text) => ({ text, call: /^\[call (\d+)\]$/.exec(text)?.[1] }));
const callUrl = (id: string | number) => `/admin/calls?call=${id}&days=30`;
</script>

<template>
    <Sheet v-model:open="open">
        <SheetContent class="flex w-full flex-col gap-0 p-0 sm:max-w-md">
            <SheetHeader
                class="border-b bg-gradient-to-br from-primary/10 via-transparent to-transparent"
            >
                <div class="flex items-center gap-3">
                    <span
                        class="relative flex size-10 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-primary to-primary/60 text-primary-foreground shadow-lg shadow-primary/30"
                    >
                        <Sparkles class="size-5" />
                        <span
                            class="absolute -right-0.5 -bottom-0.5 size-3 rounded-full border-2 border-background bg-emerald-500"
                        />
                    </span>
                    <div class="min-w-0">
                        <SheetTitle>Call assistant</SheetTitle>
                        <SheetDescription class="truncate"
                            >Watching {{ scope }}. Answers link to their
                            calls.</SheetDescription
                        >
                    </div>
                </div>
            </SheetHeader>

            <div
                ref="list"
                class="flex-1 space-y-4 overflow-y-auto p-4"
                aria-live="polite"
            >
                <div v-if="!shown.length && !pending" class="grid gap-2">
                    <p class="mb-1 text-sm text-muted-foreground">
                        Ask anything about the calls. For example:
                    </p>
                    <button
                        v-for="idea in ideas"
                        :key="idea"
                        type="button"
                        class="surface-hover group flex items-center gap-2 rounded-2xl border bg-card p-3 text-left text-sm"
                        :disabled="!available"
                        @click="ask(idea)"
                    >
                        <Sparkles
                            class="size-4 shrink-0 text-primary opacity-60 transition group-hover:opacity-100"
                        />
                        {{ idea }}
                    </button>
                </div>

                <template v-for="m in rows" :key="m.id">
                    <div
                        v-if="m.label"
                        class="flex items-center gap-3 text-xs text-muted-foreground"
                    >
                        <span class="h-px flex-1 bg-border" />{{ m.label }}
                        <span class="h-px flex-1 bg-border" />
                    </div>
                    <div
                        v-if="m.role === 'user'"
                        class="animate-in duration-300 fade-in slide-in-from-bottom-2 flex flex-col items-end gap-1"
                    >
                        <div
                            class="max-w-[85%] rounded-2xl rounded-br-md bg-primary px-4 py-2.5 text-sm break-words whitespace-pre-wrap text-primary-foreground shadow-sm"
                        >
                            {{ m.content }}
                        </div>
                        <span class="px-1 text-[11px] text-muted-foreground">{{
                            time(m.at)
                        }}</span>
                    </div>
                    <div
                        v-else
                        class="animate-in duration-500 fade-in slide-in-from-bottom-2 flex items-start gap-2.5"
                    >
                        <span
                            class="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-primary to-primary/60 text-primary-foreground shadow-md shadow-primary/20"
                        >
                            <Sparkles class="size-4" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <div
                                class="rounded-2xl rounded-tl-md border bg-card px-4 py-3 text-sm leading-relaxed break-words whitespace-pre-wrap shadow-sm"
                            >
                                <template
                                    v-for="(p, n) in parts(content(m))"
                                    :key="n"
                                >
                                    <Link
                                        v-if="p.call"
                                        :href="callUrl(p.call)"
                                        class="mx-0.5 inline-block rounded-full bg-primary/15 px-2 text-xs font-medium text-primary hover:underline"
                                        >call {{ p.call }}</Link
                                    ><template v-else>{{ p.text }}</template>
                                </template>
                                <span
                                    v-if="typing?.id === m.id"
                                    class="ml-0.5 inline-block h-4 w-0.5 translate-y-0.5 animate-pulse bg-primary"
                                />
                                <span
                                    v-if="
                                        m.citations.length &&
                                        !m.content.includes('[call ') &&
                                        typing?.id !== m.id
                                    "
                                    class="mt-2 block text-xs text-muted-foreground"
                                >
                                    Calls looked at:
                                    <Link
                                        v-for="id in m.citations"
                                        :key="id"
                                        :href="callUrl(id)"
                                        class="mr-1 inline-block rounded-full bg-primary/15 px-2 font-medium text-primary hover:underline"
                                        >call {{ id }}</Link
                                    >
                                </span>
                            </div>
                            <span
                                class="mt-1 block px-1 text-[11px] text-muted-foreground"
                                >Assistant · {{ time(m.at) }}</span
                            >
                        </div>
                    </div>
                </template>

                <template v-if="pending">
                    <div
                        class="animate-in duration-300 fade-in slide-in-from-bottom-2 flex flex-col items-end gap-1"
                    >
                        <div
                            class="max-w-[85%] rounded-2xl rounded-br-md bg-primary px-4 py-2.5 text-sm break-words text-primary-foreground shadow-sm"
                        >
                            {{ pending }}
                        </div>
                        <span class="px-1 text-[11px] text-muted-foreground"
                            >Just now</span
                        >
                    </div>
                    <div
                        class="animate-in duration-300 fade-in flex items-start gap-2.5"
                    >
                        <span
                            class="relative mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-primary to-primary/60 text-primary-foreground shadow-md shadow-primary/20"
                        >
                            <span
                                class="absolute inset-0 animate-ping rounded-xl bg-primary/40"
                            />
                            <Sparkles class="relative size-4 animate-pulse" />
                        </span>
                        <div
                            class="rounded-2xl rounded-tl-md border bg-card px-4 py-3 text-sm shadow-sm"
                        >
                            <div class="flex items-center gap-1.5">
                                <span
                                    v-for="dot in 3"
                                    :key="dot"
                                    class="size-1.5 animate-bounce rounded-full bg-primary"
                                    :style="{ animationDelay: `${dot * 140}ms` }"
                                />
                            </div>
                            <p
                                :key="step"
                                class="animate-in fade-in mt-2 bg-gradient-to-r from-muted-foreground via-foreground to-muted-foreground bg-clip-text text-transparent"
                            >
                                {{ steps[step] }}…
                            </p>
                        </div>
                    </div>
                </template>
            </div>

            <form
                class="border-t p-4 pb-[calc(1rem+env(safe-area-inset-bottom))]"
                @submit.prevent="ask(question)"
            >
                <div
                    v-if="error"
                    role="alert"
                    class="mb-2 flex items-center justify-between gap-2 rounded-xl bg-destructive/10 px-3 py-2 text-sm text-destructive"
                >
                    <span>{{ error }}</span>
                    <button
                        type="button"
                        class="flex shrink-0 items-center gap-1 font-medium hover:underline"
                        @click="retry"
                    >
                        <RotateCcw class="size-3.5" /> Try again
                    </button>
                </div>
                <div class="flex gap-2">
                    <input
                        v-model="question"
                        maxlength="500"
                        aria-label="Your question"
                        :placeholder="`Ask about ${scope}`"
                        class="min-w-0 flex-1 rounded-full border bg-card px-4 py-2 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
                        :disabled="!available"
                    />
                    <Button
                        type="submit"
                        size="icon"
                        class="rounded-full"
                        aria-label="Send"
                        :disabled="!question.trim() || !!pending || !available"
                        ><Send class="size-4"
                    /></Button>
                </div>
                <div
                    class="mt-2 flex items-center justify-between text-xs text-muted-foreground"
                >
                    <span>{{
                        available
                            ? 'Workspaces that switched the assistant off are not read.'
                            : 'The assistant is not available right now.'
                    }}</span>
                    <button
                        v-if="messages.length"
                        type="button"
                        class="flex items-center gap-1 hover:text-foreground"
                        @click="clear"
                    >
                        <Trash2 class="size-3.5" /> Clear chat
                    </button>
                </div>
            </form>
        </SheetContent>
    </Sheet>
</template>
