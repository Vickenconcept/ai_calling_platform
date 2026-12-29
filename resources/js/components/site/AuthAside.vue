<script setup lang="ts">
import {
    CalendarCheck,
    Check,
    Mic,
    PhoneCall,
    PhoneOff,
    Sparkles,
    UserRoundCheck,
    Volume2,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { useScene } from '@/composables/useScene';
import { faces } from '@/lib/faces';

/** Beside the account forms: one call playing out, and the results it adds to. */
defineProps<{ joining: boolean }>();

const talk = [
    ['a', 'Hello Mrs Bello, this is Ada from Grace Clinic. Tomorrow at 9?'],
    ['p', 'I will be travelling. Is Monday free?'],
    ['a', 'Monday at 9 is yours. Safe journey!'],
] as const;
const results = [
    {
        face: faces.grace,
        title: 'Visit moved',
        text: 'Mrs Bello, Monday 09:00',
        icon: CalendarCheck,
        tone: '#2547d9',
        at: 7.4,
    },
    {
        face: faces.tunde,
        title: 'Confirmed',
        text: 'Tunde O., tomorrow 10:00',
        icon: Check,
        tone: '#17a884',
        at: 0,
    },
    {
        face: faces.david,
        title: 'Needs a person',
        text: 'David R. asked for a nurse',
        icon: UserRoundCheck,
        tone: '#e79a1c',
        at: 0,
    },
];

const root = ref<HTMLElement | null>(null);
const { t } = useScene(root, 13, 11);
const said = computed(() => talk.filter((_, i) => t.value >= 0.8 + i * 2.2));
const ended = computed(() => t.value >= 7.4);
const speaking = computed(() => !ended.value && said.value.length > 0);
const clock = computed(
    () =>
        `0:${String(Math.round(Math.min(t.value, 7.4) * 5)).padStart(2, '0')}`,
);
const feed = computed(() => results.filter((r) => t.value >= r.at));
</script>

<template>
    <div ref="root" class="aside">
        <div class="words">
            <p class="tag">
                <Sparkles class="size-4" />AI phone calls for your business
            </p>
            <h2 v-if="joining">
                Hear your first call <em>in a few minutes.</em>
            </h2>
            <h2 v-else>Your calls are <em>waiting for you.</em></h2>
            <p class="lede">
                {{
                    joining
                        ? 'Make an agent, type your own number and let it ring you. Then give it your list.'
                        : 'See who said yes, who moved and who needs a person, all in one place.'
                }}
            </p>
        </div>

        <div class="demo" aria-hidden="true">
            <div class="card">
                <header>
                    <img :src="faces.ada" alt="" />
                    <p><b>Ada</b>AI agent, calling Mrs Bello</p>
                    <span class="state" :class="{ ended }"
                        ><i />{{ ended ? 'Ended' : clock }}</span
                    >
                </header>
                <TransitionGroup tag="ol" name="bubble">
                    <li v-for="line in said" :key="line[1]" :class="line[0]">
                        {{ line[1] }}
                    </li>
                </TransitionGroup>
                <footer>
                    <span class="wave" :class="{ live: speaking }"
                        ><i v-for="n in 14" :key="n" :style="{ '--n': n }"
                    /></span>
                    <span class="key"><Mic class="size-4" /></span>
                    <span class="key"><Volume2 class="size-4" /></span>
                    <span class="key end"><PhoneOff class="size-4" /></span>
                </footer>
            </div>

            <div class="feed">
                <p class="label">
                    <PhoneCall class="size-4" />What came back today
                </p>
                <TransitionGroup tag="ul" name="pop">
                    <li v-for="r in feed" :key="r.title">
                        <span :style="{ background: r.tone }"
                            ><component :is="r.icon" class="size-4"
                        /></span>
                        <p>
                            <b>{{ r.title }}</b
                            >{{ r.text }}
                        </p>
                        <img :src="r.face" alt="" />
                    </li>
                </TransitionGroup>
            </div>
        </div>
    </div>
</template>

<style scoped>
.aside {
    display: flex;
    width: min(560px, 100%);
    flex-direction: column;
    gap: clamp(18px, 3.4svh, 34px);
    margin: auto;
}
b {
    font-weight: 600;
}
.tag {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    color: #8fa8ff;
    font-size: 14.5px;
    font-weight: 500;
}
h2 {
    margin-top: 10px;
    font-family: 'Bricolage Grotesque', 'Onest', sans-serif;
    font-size: clamp(32px, min(3.4vw, 6svh), 52px);
    font-weight: 700;
    letter-spacing: -0.035em;
    line-height: 1.04;
}
h2 em {
    display: block;
    background: linear-gradient(90deg, #7ea2ff, #6fe0b8);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
    font-style: normal;
}
.lede {
    max-width: 46ch;
    margin-top: 12px;
    color: #c4cff0;
    line-height: 1.55;
}
.demo {
    display: grid;
    gap: 14px;
}
.card {
    overflow: hidden;
    border-radius: 22px;
    background: #f4f6fd;
    color: #0f1838;
    box-shadow: 0 40px 70px -36px #000d;
}
header {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 16px;
    background: #fff;
}
header img {
    width: 42px;
    height: 42px;
    border-radius: 50%;
}
header p {
    display: grid;
    color: #6a7490;
    font-size: 12.5px;
    line-height: 1.3;
}
header p b {
    color: #0f1838;
    font-size: 15.5px;
}
.state {
    display: flex;
    align-items: center;
    gap: 7px;
    margin-left: auto;
    padding: 4px 12px;
    border-radius: 20px;
    background: #dcf5ec;
    color: #0c6f57;
    font-size: 12.5px;
    font-weight: 500;
    font-variant-numeric: tabular-nums;
}
.state i {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: currentColor;
}
.state.ended {
    background: #eef1f7;
    color: #6a7490;
}
ol {
    display: flex;
    height: 172px;
    flex-direction: column;
    justify-content: flex-end;
    gap: 8px;
    overflow: hidden;
    padding: 10px 16px;
}
ol li {
    max-width: 82%;
    flex: none;
    padding: 9px 13px 10px;
    border-radius: 5px 15px 15px;
    background: #fff;
    box-shadow: 0 8px 18px -14px #0b1535aa;
    font-size: 13.5px;
    line-height: 1.4;
}
ol li.p {
    align-self: flex-end;
    border-radius: 15px 5px 15px 15px;
    background: #2547d9;
    color: #fff;
}
footer {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 10px 16px 14px;
}
.wave {
    display: flex;
    height: 22px;
    margin-right: auto;
    align-items: center;
    gap: 3px;
}
.wave i {
    width: 3px;
    height: 4px;
    border-radius: 3px;
    background: #2547d9;
}
.wave.live i {
    animation: talk 0.6s calc(var(--n) * -0.11s) ease-in-out infinite alternate;
}
@keyframes talk {
    to {
        height: 22px;
    }
}
.key {
    display: grid;
    width: 34px;
    height: 34px;
    place-items: center;
    border-radius: 50%;
    background: #e3e8f7;
}
.key.end {
    background: #e5484d;
    color: #fff;
}
.label {
    display: flex;
    align-items: center;
    gap: 8px;
    color: #9fadd6;
    font-size: 13px;
}
ul {
    display: grid;
    min-height: 178px;
    align-content: start;
    gap: 8px;
    margin-top: 10px;
}
ul li {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 9px 12px;
    border: 1px solid #ffffff1c;
    border-radius: 14px;
    background: #ffffff0f;
}
ul li > span {
    display: grid;
    width: 34px;
    height: 34px;
    place-items: center;
    border-radius: 11px;
}
ul p {
    display: grid;
    color: #aebbe0;
    font-size: 12.5px;
    line-height: 1.35;
}
ul p b {
    color: #fff;
    font-size: 14px;
}
ul img {
    width: 30px;
    height: 30px;
    margin-left: auto;
    border-radius: 50%;
}
.bubble-enter-active,
.pop-enter-active,
.pop-move {
    transition:
        opacity 0.4s,
        transform 0.45s cubic-bezier(0.2, 0.9, 0.2, 1.15);
}
.bubble-enter-from {
    opacity: 0;
    transform: translateY(14px) scale(0.94);
}
.pop-enter-from {
    opacity: 0;
    transform: translateX(-30px);
}
.pop-leave-active {
    display: none;
}
/* Short screens keep the call and drop the list under it. */
@media (max-height: 780px) {
    .feed {
        display: none;
    }
}
@media (prefers-reduced-motion: reduce) {
    .aside * {
        animation: none !important;
        transition: none !important;
    }
}
</style>
