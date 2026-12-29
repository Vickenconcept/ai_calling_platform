<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import AgentAvatar from '@/components/calling/AgentAvatar.vue';

/** What the assistant shows while it works on an answer. */
const stages = [
    'Reading your calls',
    'Looking for patterns',
    'Writing your answer',
];
const stage = ref(0);
let timer: ReturnType<typeof setInterval> | undefined;

// Moves forward and stays on the last step: it never pretends to start over.
onMounted(
    () =>
        (timer = setInterval(
            () => (stage.value = Math.min(stage.value + 1, stages.length - 1)),
            2500,
        )),
);
onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
    <div class="flex animate-rise items-end gap-2" role="status">
        <span class="relative shrink-0">
            <span class="ring" aria-hidden="true" />
            <AgentAvatar template="receptionist" class="relative size-8" />
        </span>
        <div class="rounded-2xl rounded-bl-md border bg-card px-4 py-3">
            <div class="flex items-center gap-3">
                <span class="flex h-4 items-center gap-1" aria-hidden="true">
                    <i
                        v-for="n in 5"
                        :key="n"
                        class="bar"
                        :style="{ animationDelay: `${n * -0.13}s` }"
                    />
                </span>
                <Transition name="stage" mode="out-in">
                    <span :key="stage" class="shimmer text-sm font-medium"
                        >{{ stages[stage] }}…</span
                    >
                </Transition>
            </div>
            <!-- A hint of the answer taking shape. -->
            <div class="mt-3 grid w-52 gap-1.5" aria-hidden="true">
                <span class="line w-full" />
                <span class="line w-4/5" />
                <span class="line w-3/5" />
            </div>
        </div>
    </div>
</template>

<style scoped>
.ring {
    position: absolute;
    inset: -6px;
    border-radius: 999px;
    border: 2px solid transparent;
    border-top-color: var(--primary);
    border-right-color: var(--primary);
    animation: turn 1s linear infinite;
}
.bar {
    width: 3px;
    height: 100%;
    border-radius: 3px;
    background: var(--primary);
    animation: speak 0.9s ease-in-out infinite;
}
.shimmer {
    background: linear-gradient(
        90deg,
        var(--muted-foreground) 35%,
        var(--foreground) 50%,
        var(--muted-foreground) 65%
    );
    background-size: 250% 100%;
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
    animation: sweep 1.8s linear infinite;
}
.line {
    height: 6px;
    border-radius: 6px;
    background: linear-gradient(
        90deg,
        var(--muted) 30%,
        color-mix(in oklab, var(--primary) 22%, var(--muted)) 50%,
        var(--muted) 70%
    );
    background-size: 250% 100%;
    animation: sweep 1.4s linear infinite;
}
.stage-enter-active,
.stage-leave-active {
    transition:
        opacity 0.25s,
        transform 0.25s;
}
.stage-enter-from {
    opacity: 0;
    transform: translateY(6px);
}
.stage-leave-to {
    opacity: 0;
    transform: translateY(-6px);
}
@keyframes turn {
    to {
        transform: rotate(360deg);
    }
}
@keyframes speak {
    0%,
    100% {
        transform: scaleY(0.3);
    }
    50% {
        transform: scaleY(1);
    }
}
@keyframes sweep {
    from {
        background-position: 100% 0;
    }
    to {
        background-position: -150% 0;
    }
}
@media (prefers-reduced-motion: reduce) {
    .ring,
    .bar,
    .shimmer,
    .line {
        animation: none;
    }
}
</style>
