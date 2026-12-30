<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import AgentAvatar from '@/components/calling/AgentAvatar.vue';
import InitialsAvatar from '@/components/calling/InitialsAvatar.vue';

const props = defineProps<{
    /** Saved as one "Agent: …" or "User: …" line for each thing said. */
    transcript: string;
    agentName: string;
    template?: string | null;
    personName: string;
    /** A call still going on: the newest words are followed, and dots show more may come. */
    live?: boolean;
}>();

type Turn = { agent: boolean; parts: { text: string; unclear: boolean }[] };

/** One bubble group for each turn: a voice service often splits a sentence into several lines. */
const turns = computed(() => {
    const list: Turn[] = [];

    for (const line of props.transcript.split('\n')) {
        const said = line.match(/^(agent|user):\s*(.*)$/i);
        const agent = said
            ? said[1].toLowerCase() === 'agent'
            : (list.at(-1)?.agent ?? true);
        const text = (said ? said[2] : line).trim();

        if (!text) {
            continue;
        }

        const unclear = /^\((unintelligible|inaudible)[^)]*\)$/i.test(text);
        const part = {
            text: unclear ? 'Not clear enough to hear' : text,
            unclear,
        };
        const last = list.at(-1);

        if (last?.agent === agent) {
            const previous = last.parts.at(-1)!;

            // A sentence cut in two is joined back; a finished one gets its own bubble.
            if (
                !unclear &&
                !previous.unclear &&
                !/[.?!…]$/.test(previous.text)
            ) {
                previous.text += ` ${text}`;
            } else {
                last.parts.push(part);
            }
        } else {
            list.push({ agent, parts: [part] });
        }
    }

    return list;
});

const box = ref<HTMLElement | null>(null);
const follow = () => {
    if (props.live && box.value) {
        box.value.scrollTop = box.value.scrollHeight;
    }
};
watch(
    () => props.transcript,
    () => nextTick(follow),
);
onMounted(follow);
</script>

<template>
    <div
        ref="box"
        class="[scrollbar-width:thin] [scrollbar-color:var(--border)_transparent] space-y-4 overflow-y-auto rounded-2xl bg-muted/50 p-4 text-left"
        role="log"
        aria-label="What was said"
    >
        <div
            v-for="(turn, i) in turns"
            :key="i"
            class="flex items-end gap-2.5"
            :class="turn.agent ? '' : 'flex-row-reverse'"
        >
            <AgentAvatar
                v-if="turn.agent"
                :template="template"
                class="size-8 !ring-2"
            />
            <InitialsAvatar v-else :name="personName" class="!size-8 text-xs" />
            <div
                class="flex max-w-[80%] flex-col gap-1"
                :class="turn.agent ? 'items-start' : 'items-end'"
            >
                <span class="px-1 text-xs font-medium text-muted-foreground">{{
                    turn.agent ? agentName : personName
                }}</span>
                <p
                    v-for="(part, j) in turn.parts"
                    :key="j"
                    class="rounded-2xl px-4 py-2.5 text-sm leading-relaxed break-words shadow-sm"
                    :class="[
                        turn.agent
                            ? 'rounded-bl-md bg-card text-card-foreground'
                            : 'rounded-br-md bg-primary text-primary-foreground',
                        part.unclear && 'italic opacity-70',
                    ]"
                >
                    {{ part.text }}
                </p>
            </div>
        </div>
        <div
            v-if="live"
            class="flex justify-center gap-1 py-1"
            aria-hidden="true"
        >
            <span
                v-for="n in 3"
                :key="n"
                class="size-1.5 animate-bounce rounded-full bg-muted-foreground/60 motion-reduce:animate-none"
                :style="{ animationDelay: `${n * 150}ms` }"
            />
        </div>
    </div>
</template>
