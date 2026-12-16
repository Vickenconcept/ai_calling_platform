<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Bot, LoaderCircle, Send, Trash2 } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useTeamUrl } from '@/composables/useTeamUrl';

export type Chat = {
    messages: {
        id: number;
        role: string;
        content: string;
        citations: number[];
    }[];
    available: boolean;
    left: number;
    person: string;
};

const props = defineProps<{ chat: Chat; withTests: boolean }>();
const open = defineModel<boolean>('open', { required: true });
const { teamUrl } = useTeamUrl();

const question = ref('');
const pending = ref('');
const error = ref('');
const list = ref<HTMLElement | null>(null);
const ideas = computed(() => [
    `What are ${props.chat.person}s complaining about?`,
    'What changed since last week?',
    'Which questions could my agent not answer?',
    'What should I fix first?',
]);

const bottom = () =>
    nextTick(() => list.value?.scrollTo({ top: list.value.scrollHeight }));
watch(open, (isOpen) => isOpen && bottom());
watch(() => props.chat.messages.length, bottom);

const ask = (text: string) => {
    const asked = text.trim();

    if (!asked || pending.value || !props.chat.available) {
        return;
    }

    pending.value = asked;
    question.value = '';
    error.value = '';
    bottom();
    router.post(
        teamUrl('/calling/insights/chat'),
        { question: asked, tests: props.withTests },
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
    router.delete(teamUrl('/calling/insights/chat'), {
        preserveScroll: true,
        preserveState: true,
    });

// An answer is plain text with [call 12] marks, shown as links.
const parts = (content: string) =>
    content
        .split(/(\[call \d+\])/)
        .map((text) => ({ text, call: /^\[call (\d+)\]$/.exec(text)?.[1] }));
</script>

<template>
    <Sheet v-model:open="open">
        <SheetContent class="flex w-full flex-col gap-0 p-0 sm:max-w-md">
            <SheetHeader class="border-b">
                <SheetTitle class="flex items-center gap-2"
                    ><Bot class="size-5 text-primary" /> Ask your
                    calls</SheetTitle
                >
                <SheetDescription
                    >Answers come from your own calls, with links to
                    them.</SheetDescription
                >
            </SheetHeader>

            <div
                ref="list"
                class="flex-1 space-y-3 overflow-y-auto p-4"
                aria-live="polite"
            >
                <div
                    v-if="!chat.messages.length && !pending"
                    class="grid gap-2"
                >
                    <button
                        v-for="idea in ideas"
                        :key="idea"
                        type="button"
                        class="surface-hover rounded-2xl border bg-card p-3 text-left text-sm"
                        :disabled="!chat.available"
                        @click="ask(idea)"
                    >
                        {{ idea }}
                    </button>
                </div>
                <div
                    v-for="m in chat.messages"
                    :key="m.id"
                    class="max-w-[88%] rounded-2xl px-4 py-2.5 text-sm break-words whitespace-pre-wrap"
                    :class="
                        m.role === 'user'
                            ? 'ml-auto bg-primary text-primary-foreground'
                            : 'bg-muted'
                    "
                >
                    <template v-for="(p, n) in parts(m.content)" :key="n">
                        <Link
                            v-if="p.call"
                            :href="teamUrl(`/calling/calls/${p.call}`)"
                            class="mx-0.5 inline-block rounded-full bg-primary/15 px-2 text-xs font-medium text-primary hover:underline"
                            >call {{ p.call }}</Link
                        ><template v-else>{{ p.text }}</template>
                    </template>
                    <span
                        v-if="
                            m.citations.length && !m.content.includes('[call ')
                        "
                        class="mt-2 block text-xs text-muted-foreground"
                    >
                        Calls looked at:
                        <Link
                            v-for="id in m.citations"
                            :key="id"
                            :href="teamUrl(`/calling/calls/${id}`)"
                            class="mr-1 inline-block rounded-full bg-primary/15 px-2 font-medium text-primary hover:underline"
                            >call {{ id }}</Link
                        >
                    </span>
                </div>
                <template v-if="pending">
                    <div
                        class="ml-auto max-w-[88%] rounded-2xl bg-primary px-4 py-2.5 text-sm text-primary-foreground"
                    >
                        {{ pending }}
                    </div>
                    <div
                        class="flex w-fit items-center gap-2 rounded-2xl bg-muted px-4 py-2.5 text-sm text-muted-foreground"
                    >
                        <LoaderCircle class="size-4 animate-spin" /> Reading
                        your calls…
                    </div>
                </template>
            </div>

            <form
                class="border-t p-4 pb-[calc(1rem+env(safe-area-inset-bottom))]"
                @submit.prevent="ask(question)"
            >
                <p
                    v-if="error"
                    role="alert"
                    class="mb-2 text-sm text-destructive"
                >
                    {{ error }}
                </p>
                <div class="flex gap-2">
                    <input
                        v-model="question"
                        maxlength="500"
                        aria-label="Your question"
                        placeholder="Ask about your calls"
                        class="min-w-0 flex-1 rounded-full border bg-card px-4 py-2 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
                        :disabled="!chat.available"
                    />
                    <Button
                        type="submit"
                        size="icon"
                        class="rounded-full"
                        aria-label="Send"
                        :disabled="
                            !question.trim() || !!pending || !chat.available
                        "
                        ><Send class="size-4"
                    /></Button>
                </div>
                <div
                    class="mt-2 flex items-center justify-between text-xs text-muted-foreground"
                >
                    <span>{{
                        chat.available
                            ? `${chat.left} questions left this month`
                            : 'The assistant is not available right now.'
                    }}</span>
                    <button
                        v-if="chat.messages.length"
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
