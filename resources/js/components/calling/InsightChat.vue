<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import {
    ArrowUp,
    CircleHelp,
    Lightbulb,
    MessageSquareWarning,
    PhoneCall,
    Sparkle,
    Trash2,
    TrendingUp,
} from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import AgentAvatar from '@/components/calling/AgentAvatar.vue';
import ChatThinking from '@/components/calling/ChatThinking.vue';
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
    {
        text: `What are ${props.chat.person}s complaining about?`,
        icon: MessageSquareWarning,
        tone: 'bg-rose-500',
    },
    {
        text: 'What changed since last week?',
        icon: TrendingUp,
        tone: 'bg-emerald-600',
    },
    {
        text: 'Which questions could my agent not answer?',
        icon: CircleHelp,
        tone: 'bg-amber-500',
    },
    {
        text: 'What should I fix first?',
        icon: Lightbulb,
        tone: 'bg-violet-600',
    },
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
        <SheetContent
            class="flex w-full flex-col gap-0 bg-background p-0 sm:max-w-lg"
        >
            <SheetHeader
                class="flex-row items-center gap-3 border-b bg-card py-4 pr-12"
            >
                <span class="relative">
                    <AgentAvatar template="receptionist" class="size-12" />
                    <span
                        v-if="chat.available"
                        class="absolute right-0 bottom-0 size-3 rounded-full bg-emerald-500 ring-2 ring-background"
                    />
                </span>
                <div class="min-w-0">
                    <SheetTitle>Ask your calls</SheetTitle>
                    <SheetDescription
                        >Answers come from your own calls, with links to
                        them.</SheetDescription
                    >
                </div>
            </SheetHeader>

            <div
                ref="list"
                class="flex-1 space-y-4 overflow-y-auto p-4"
                aria-live="polite"
            >
                <div
                    v-if="!chat.messages.length && !pending"
                    class="grid gap-2"
                >
                    <div class="flex flex-col items-center gap-3 py-6">
                        <AgentAvatar template="receptionist" class="size-20" />
                        <p class="text-center text-sm text-muted-foreground">
                            What would you like to know about your calls?
                        </p>
                    </div>
                    <button
                        v-for="idea in ideas"
                        :key="idea.text"
                        type="button"
                        class="flex items-center gap-3 rounded-2xl border surface-hover bg-card p-3 text-left text-sm font-medium"
                        :disabled="!chat.available"
                        @click="ask(idea.text)"
                    >
                        <span
                            class="grid size-9 shrink-0 place-items-center rounded-xl text-white"
                            :class="idea.tone"
                            ><component :is="idea.icon" class="size-4"
                        /></span>
                        {{ idea.text }}
                    </button>
                </div>
                <div
                    v-for="m in chat.messages"
                    :key="m.id"
                    class="flex items-end gap-2"
                    :class="m.role === 'user' && 'justify-end'"
                >
                    <AgentAvatar
                        v-if="m.role !== 'user'"
                        template="receptionist"
                        class="size-8"
                    />
                    <div
                        class="max-w-[85%] min-w-0 rounded-2xl px-4 py-2.5 text-sm break-words whitespace-pre-wrap"
                        :class="
                            m.role === 'user'
                                ? 'rounded-br-md bg-primary text-primary-foreground'
                                : 'rounded-bl-md border bg-card'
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
                                m.citations.length &&
                                !m.content.includes('[call ')
                            "
                            class="mt-3 flex flex-wrap items-center gap-1.5 border-t pt-2.5"
                        >
                            <span class="text-xs text-muted-foreground"
                                >From</span
                            >
                            <Link
                                v-for="id in m.citations"
                                :key="id"
                                :href="teamUrl(`/calling/calls/${id}`)"
                                class="inline-flex items-center gap-1 rounded-full bg-primary/10 px-2.5 py-1 text-xs font-medium text-primary hover:bg-primary/20"
                                ><PhoneCall class="size-3" />call {{ id }}</Link
                            >
                        </span>
                    </div>
                </div>
                <template v-if="pending">
                    <div
                        class="ml-auto max-w-[88%] rounded-2xl bg-primary px-4 py-2.5 text-sm text-primary-foreground"
                    >
                        {{ pending }}
                    </div>
                    <ChatThinking />
                </template>
            </div>

            <form
                class="border-t bg-card p-4 pb-[calc(1rem+env(safe-area-inset-bottom))]"
                @submit.prevent="ask(question)"
            >
                <p
                    v-if="error"
                    role="alert"
                    class="mb-2 text-sm text-destructive"
                >
                    {{ error }}
                </p>
                <div
                    v-if="chat.messages.length && chat.available"
                    class="mb-3 flex [scrollbar-width:none] gap-2 overflow-x-auto"
                >
                    <button
                        v-for="idea in ideas"
                        :key="idea.text"
                        type="button"
                        class="flex shrink-0 items-center gap-1.5 rounded-full border bg-background px-3 py-1.5 text-xs font-medium transition-colors hover:border-primary/40"
                        :disabled="!!pending"
                        @click="ask(idea.text)"
                    >
                        <Sparkle class="size-3 text-primary" />{{ idea.text }}
                    </button>
                </div>
                <div
                    class="flex items-center gap-2 rounded-2xl border bg-background p-1.5 pl-4 focus-within:border-primary focus-within:ring-4 focus-within:ring-primary/10"
                >
                    <input
                        v-model="question"
                        maxlength="500"
                        aria-label="Your question"
                        placeholder="Ask about your calls"
                        class="min-w-0 flex-1 bg-transparent py-1.5 text-sm outline-none"
                        :disabled="!chat.available"
                    />
                    <Button
                        type="submit"
                        size="icon"
                        class="rounded-xl"
                        aria-label="Send"
                        :disabled="
                            !question.trim() || !!pending || !chat.available
                        "
                        ><ArrowUp class="size-4"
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
