<script setup lang="ts">
import { AudioLines, Clock3, Languages, MessageCircle } from '@lucide/vue';
import { onBeforeUnmount, ref, watch } from 'vue';
import { faces } from '@/lib/faces';

/** Common questions, answered by the agent rather than hidden in a list. */
defineProps<{ questions: { ask: string; answer: string }[] }>();
const at = ref(0);
// A moment of typing before each answer, as a person would.
const typing = ref(false);
let wait: ReturnType<typeof setTimeout> | undefined;
watch(at, () => {
    clearTimeout(wait);
    typing.value = true;
    wait = setTimeout(() => (typing.value = false), 650);
});
onBeforeUnmount(() => clearTimeout(wait));
</script>

<template>
    <div class="ada">
        <div class="stand" data-reveal>
            <span class="halo" aria-hidden="true" />
            <span class="float one"><AudioLines class="size-4" />Speaking</span>
            <span class="float two"
                ><Clock3 class="size-4" />Awake all day</span
            >
            <span class="float three"
                ><Languages class="size-4" />Many accents</span
            >
            <img :src="faces.ada" alt="Ada, an AI agent" loading="lazy" />
            <Transition name="say" mode="out-in">
                <p v-if="typing" key="typing" class="typing"><i /><i /><i /></p>
                <p v-else :key="at" aria-live="polite">
                    {{ questions[at].answer }}
                </p>
            </Transition>
        </div>
        <div>
            <p class="eyebrow">
                <span><MessageCircle class="size-4" /></span>Questions
            </p>
            <h2>Ask Ada.</h2>
            <p class="lead">
                Tap a question. She answers the way she would on a call.
            </p>
            <div class="asks">
                <button
                    v-for="(q, i) in questions"
                    :key="q.ask"
                    type="button"
                    :aria-pressed="at === i"
                    @click="at = i"
                >
                    {{ q.ask }}
                </button>
            </div>
        </div>
    </div>
</template>

<style scoped>
.ada {
    display: grid;
    grid-template-columns: 1.1fr 1fr;
    align-items: center;
    gap: clamp(36px, 6vw, 90px);
}
.stand {
    display: grid;
    height: 580px;
    grid-template-rows: minmax(0, 1fr) auto;
    overflow: hidden;
    border-radius: 28px;
    background: #f3f1ee;
}
.halo {
    position: absolute;
    top: 8%;
    left: 50%;
    width: 380px;
    height: 380px;
    border: 2px solid #2547d933;
    border-radius: 50%;
    transform: translateX(-50%);
    animation: halo 3.2s ease-out infinite;
}
@keyframes halo {
    from {
        opacity: 1;
        transform: translateX(-50%) scale(0.75);
    }
    to {
        opacity: 0;
        transform: translateX(-50%) scale(1.3);
    }
}
.float {
    position: absolute;
    z-index: 1;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 9px 15px 9px 12px;
    border-radius: 40px;
    background: #fff;
    box-shadow: 0 16px 34px -18px #0b153599;
    color: #0f1838;
    font-size: 14px;
    font-weight: 500;
    animation: bob 4.5s ease-in-out infinite alternate;
}
.float svg {
    color: #2547d9;
}
.one {
    top: 24px;
    left: 22px;
}
.two {
    top: 38%;
    right: 18px;
    animation-delay: -1.6s;
}
.three {
    bottom: 34%;
    left: 18px;
    animation-delay: -3s;
}
@keyframes bob {
    to {
        transform: translateY(-12px);
    }
}
.typing {
    display: flex !important;
    gap: 7px;
}
.typing i {
    width: 9px;
    height: 9px;
    border-radius: 50%;
    background: #8fa2dd;
    animation: blink 0.5s ease-in-out infinite alternate;
}
.typing i:nth-child(2) {
    animation-delay: 0.15s;
}
.typing i:nth-child(3) {
    animation-delay: 0.3s;
}
@keyframes blink {
    to {
        opacity: 0.25;
        transform: translateY(-4px);
    }
}
.eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 18px;
    padding: 6px 16px 6px 7px;
    border-radius: 40px;
    background: #fff;
    box-shadow: 0 0 0 1px #2547d921;
    color: #2547d9;
    font-size: 14.5px;
    font-weight: 600;
}
.eyebrow span {
    display: grid;
    width: 28px;
    height: 28px;
    place-items: center;
    border-radius: 50%;
    background: #2547d9;
    color: #fff;
}
.lead {
    margin-top: 14px;
    color: #58617a;
    font-size: 18px;
}
.stand img {
    width: 100%;
    height: 100%;
    object-fit: contain;
    object-position: 50% 100%;
}
.stand p {
    display: grid;
    min-height: 5.6em;
    align-items: center;
    padding: 18px 28px 20px;
    background: #0b1535;
    color: #fff;
    font-size: 19px;
    font-weight: 500;
    letter-spacing: -0.012em;
    line-height: 1.42;
}
h2 {
    font-family: 'Bricolage Grotesque', 'Onest', sans-serif;
    font-size: clamp(36px, 4.6vw, 66px);
    font-weight: 700;
    letter-spacing: -0.035em;
    line-height: 1.05;
}
.asks {
    display: grid;
    justify-items: start;
    gap: 10px;
    margin-top: 30px;
}
.asks button {
    padding: 14px 22px 15px;
    border-radius: 20px 20px 5px;
    background: #fff;
    box-shadow: 0 10px 26px -20px #0b153599;
    font-size: 18px;
    font-weight: 500;
    text-align: left;
    transition:
        background-color 0.2s,
        color 0.2s,
        transform 0.2s;
}
.asks button:hover {
    transform: translateX(5px);
    background: #dfe7fa;
}
.asks button[aria-pressed='true'] {
    background: #2547d9;
    color: #fff;
}
.asks button:focus-visible {
    outline: 2px solid #2547d9;
    outline-offset: 3px;
}
.say-enter-active,
.say-leave-active {
    transition:
        opacity 0.2s,
        transform 0.3s cubic-bezier(0.2, 0.8, 0.2, 1);
}
.say-enter-from {
    opacity: 0;
    transform: translateY(14px);
}
.say-leave-to {
    opacity: 0;
}
@media (prefers-reduced-motion: reduce) {
    .ada * {
        animation: none !important;
    }
}
@media (max-width: 1020px) {
    .ada {
        grid-template-columns: minmax(0, 1fr);
    }
    .stand {
        height: 520px;
    }
    .stand p {
        min-height: 7.4em;
        padding-inline: 20px;
        font-size: 17px;
    }
}
</style>
