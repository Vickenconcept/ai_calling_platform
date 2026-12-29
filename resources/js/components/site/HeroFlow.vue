<script setup lang="ts">
import {
    CalendarCheck,
    CalendarClock,
    Check,
    FileSpreadsheet,
    Mic,
    Phone,
    PhoneCall,
    PhoneOff,
    UserRoundCheck,
    Volume2,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { useScene } from '@/composables/useScene';
import { faces } from '@/lib/faces';

/**
 * The first screen: the page's words on the left (the slot), and beside them the whole product in order:
 * 1 your list, 2 the phone working through it, 3 what came of each call. Each part carries its own number.
 */
const TURN = 9;
const calls = [
    {
        name: 'Tunde Okafor',
        face: faces.tunde,
        talk: [
            [
                'a',
                'Hi Tunde, Ada from Grace Clinic. Your check-up is tomorrow at 10. Can you make it?',
            ],
            ['p', 'Could I come at 11 instead?'],
            ['a', 'Of course. 11 it is. See you then!'],
        ],
        result: 'Visit moved',
        detail: 'Tomorrow, 11:00',
        icon: CalendarCheck,
        tone: 'green',
    },
    {
        name: 'Amina Bello',
        face: faces.bello,
        talk: [
            ['a', 'Good morning Mrs Bello. Will we see you tomorrow at 9?'],
            ['p', 'I am travelling. Is Monday free?'],
            ['a', 'Monday at 9 is yours. Safe journey!'],
        ],
        result: 'Booked for Monday',
        detail: 'Monday, 09:00',
        icon: CalendarClock,
        tone: 'blue',
    },
    {
        name: 'David Romero',
        face: faces.david,
        talk: [
            ['a', 'Hello David, Ada from Grace Clinic about your visit.'],
            ['p', 'Can a nurse ring me about my results?'],
            ['a', 'I will ask one to call you today.'],
        ],
        result: 'Needs a person',
        detail: 'A nurse to ring David',
        icon: UserRoundCheck,
        tone: 'amber',
    },
] as const;

const root = ref<HTMLElement | null>(null);
const { t } = useScene(root, TURN * calls.length + 2, TURN * calls.length + 1);
const turn = computed(() =>
    Math.min(calls.length - 1, Math.floor(t.value / TURN)),
);
const into = computed(() => t.value - turn.value * TURN);
const call = computed(() => calls[turn.value]);
const over = computed(() => t.value >= TURN * calls.length);
const stage = computed(() =>
    over.value || into.value > 7.4
        ? 'ended'
        : into.value < 1.6
          ? 'ringing'
          : 'talking',
);
const said = computed(() =>
    call.value.talk.filter((_, i) => into.value >= 1.8 + i * 1.9),
);
const speaking = computed(() =>
    stage.value === 'talking' ? said.value.at(-1)?.[0] : null,
);
const clock = computed(
    () =>
        `0:${String(Math.max(0, Math.round((into.value - 1.6) * 6))).padStart(2, '0')}`,
);
const done = (i: number) => t.value >= i * TURN + 7.4;
const finished = computed(() => calls.filter((_, i) => done(i)));
const progress = computed(() => 34 + finished.value.length);
const step = computed(() =>
    stage.value === 'ended' ? 2 : into.value < 0.8 && !turn.value ? 0 : 1,
);
</script>

<template>
    <div ref="root" class="hero-grid">
        <div class="words">
            <slot />
        </div>

        <div class="stage" aria-hidden="true">
            <aside class="before">
                <p class="step" :class="{ on: step === 0 }">
                    <b>1</b>Your list
                </p>
                <div class="card list">
                    <p class="file">
                        <span><FileSpreadsheet class="size-5" /></span>
                        <span><b>patients.csv</b>120 people</span>
                    </p>
                    <ul>
                        <li
                            v-for="(c, i) in calls"
                            :key="c.name"
                            :class="{ on: turn === i && !over }"
                        >
                            <img :src="c.face" alt="" />
                            <span>{{ c.name }}</span>
                            <i :class="{ done: done(i) }">
                                <Check v-if="done(i)" class="size-3" />
                                <PhoneCall
                                    v-else-if="turn === i"
                                    class="size-3.5"
                                />
                            </i>
                        </li>
                    </ul>
                    <div class="meter">
                        <s :style="{ width: `${(progress / 120) * 100}%` }" />
                    </div>
                    <p class="count">{{ progress }} of 120 called</p>
                </div>
            </aside>

            <div class="phone">
                <p class="step on-phone" :class="{ on: step === 1 }">
                    <b>2</b>The call
                </p>

                <span class="notch" />
                <div class="screen">
                    <div
                        v-if="stage === 'ringing'"
                        :key="'r' + turn"
                        class="ringing"
                    >
                        <p class="small">Incoming call</p>
                        <span class="pulse"
                            ><i /><i /><i /><img :src="faces.ada" alt=""
                        /></span>
                        <p class="who">Grace Clinic</p>
                        <p class="small">to {{ call.name }}</p>
                        <span class="answer"><Phone class="size-6" /></span>
                    </div>
                    <div v-else :key="'t' + turn" class="talking">
                        <header>
                            <img :src="faces.ada" alt="" />
                            <p>
                                <b>Ada</b
                                >{{ stage === 'ended' ? 'Call ended' : clock }}
                            </p>
                            <span
                                class="wave"
                                :class="{ live: speaking === 'a' }"
                                ><i
                                    v-for="n in 6"
                                    :key="n"
                                    :style="{ '--n': n }"
                            /></span>
                        </header>
                        <TransitionGroup tag="ol" name="bubble" class="chat">
                            <li
                                v-for="line in said"
                                :key="line[1]"
                                :class="line[0]"
                            >
                                {{ line[1] }}
                            </li>
                        </TransitionGroup>
                        <p class="keys">
                            <span><Mic class="size-4" /></span
                            ><span><Volume2 class="size-4" /></span
                            ><span class="end"
                                ><PhoneOff class="size-4"
                            /></span>
                        </p>
                    </div>
                </div>
            </div>

            <aside class="after">
                <p class="step" :class="{ on: step === 2 }">
                    <b>3</b>The results
                </p>
                <div class="results">
                    <TransitionGroup name="pop">
                        <div
                            v-for="c in finished"
                            :key="c.name"
                            class="card result"
                            :class="c.tone"
                        >
                            <span class="badge"
                                ><component :is="c.icon" class="size-4.5"
                            /></span>
                            <p>
                                <b>{{ c.result }}</b>{{ c.detail }}
                            </p>
                        </div>
                    </TransitionGroup>
                </div>
            </aside>
        </div>
    </div>
</template>

<style scoped>
.hero-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: center;
    gap: clamp(24px, 3.5vw, 64px);
    text-align: left;
}
b {
    font-weight: 600;
}
.words {
    container-type: inline-size;
}
/* The phone and its cards sit further out than the text margin, which leaves the words more room. */
.hero-grid {
    padding-right: calc(var(--gutter, 22px) * 0.4);
}

.step {
    display: flex;
    width: max-content;
    align-items: center;
    gap: 8px;
    padding: 5px 13px 5px 5px;
    border: 1px solid #ffffff30;
    border-radius: 30px;
    background: #16214a;
    color: #c4cff0;
    font-size: 13.5px;
    font-weight: 500;
    white-space: nowrap;
    transition:
        background-color 0.35s,
        color 0.35s,
        border-color 0.35s;
}
.step b {
    display: grid;
    width: 22px;
    height: 22px;
    place-items: center;
    border-radius: 50%;
    background: #ffffff1f;
    font-size: 12px;
}
.step.on {
    border-color: #8aa2ff;
    background: #2f5bea;
    color: #fff;
}
.step.on b {
    background: #fff;
    color: #2547d9;
}
.on-phone {
    position: absolute;
    z-index: 4;
    top: -15px;
    left: 50%;
    translate: -50% 0;
}

.stage {
    display: flex;
    align-items: center;
}
/* As tall as the screen allows: the conversation takes up the slack, so nothing is ever scaled down. */
.phone {
    position: relative;
    flex: none;
    height: clamp(460px, calc(100svh - 196px), 620px);
    aspect-ratio: 0.55;
    padding: 10px;
    border: 1px solid #ffffff38;
    border-radius: 50px;
    background: linear-gradient(160deg, #46517a, #10162c 40%, #2a3358);
    box-shadow:
        0 50px 90px -40px #000,
        0 0 100px -20px #2f5beaaa;
}
.notch {
    position: absolute;
    z-index: 2;
    top: 20px;
    left: 50%;
    width: 92px;
    height: 24px;
    border-radius: 20px;
    background: #05081a;
    transform: translateX(-50%);
}
.screen {
    height: 100%;
    overflow: hidden;
    border-radius: 41px;
    background: #f4f6fd;
    color: #0f1838;
}
.ringing {
    display: flex;
    height: 100%;
    background: linear-gradient(#1d2f72, #0b1535);
    color: #fff;
    flex-direction: column;
    align-items: center;
    padding: 58px 20px 30px;
    text-align: center;
}
.small {
    color: #aebbe6;
    font-size: 14.5px;
}
.pulse {
    position: relative;
    display: grid;
    width: 128px;
    height: 128px;
    margin: 36px 0 26px;
    place-items: center;
}
.pulse img {
    position: relative;
    width: 128px;
    height: 128px;
    border-radius: 50%;
}
.pulse i {
    position: absolute;
    inset: 0;
    border: 2px solid #ffffff66;
    border-radius: 50%;
    animation: out 1.5s ease-out infinite;
}
.pulse i:nth-child(2) {
    animation-delay: -0.5s;
}
.pulse i:nth-child(3) {
    animation-delay: -1s;
}
@keyframes out {
    to {
        opacity: 0;
        transform: scale(1.75);
    }
}
.who {
    font-size: 25px;
    font-weight: 600;
    letter-spacing: -0.02em;
}
.answer {
    display: grid;
    width: 66px;
    height: 66px;
    margin-top: auto;
    place-items: center;
    border-radius: 50%;
    background: #1fbf7a;
    animation: shake 0.9s ease-in-out infinite;
}
@keyframes shake {
    20% {
        transform: rotate(-14deg) scale(1.08);
    }
    40% {
        transform: rotate(12deg) scale(1.08);
    }
    60% {
        transform: rotate(-7deg);
    }
}

.talking {
    display: flex;
    height: 100%;
    flex-direction: column;
}
.talking header {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 48px 18px 13px;
    background: #fff;
    box-shadow: 0 1px 0 #e3e8f5;
}
.talking header img {
    width: 44px;
    height: 44px;
    border-radius: 50%;
}
.talking header p {
    display: grid;
    color: #6a7490;
    font-size: 12.5px;
    line-height: 1.25;
    font-variant-numeric: tabular-nums;
}
.talking header b {
    color: #0f1838;
    font-size: 16px;
}
.wave {
    display: flex;
    height: 24px;
    margin-left: auto;
    align-items: center;
    gap: 3px;
}
.wave i {
    width: 3px;
    height: 5px;
    border-radius: 3px;
    background: #2547d9;
}
.wave.live i {
    animation: talk 0.6s calc(var(--n) * -0.11s) ease-in-out infinite alternate;
}
@keyframes talk {
    to {
        height: 24px;
    }
}
.chat {
    display: flex;
    flex: 1;
    flex-direction: column;
    justify-content: flex-end;
    gap: 9px;
    overflow: hidden;
    padding: 12px 14px;
}
.chat li {
    max-width: 88%;
    padding: 11px 14px 12px;
    border-radius: 18px 18px 18px 5px;
    background: #fff;
    box-shadow: 0 6px 16px -12px #0b1535aa;
    font-size: 14.5px;
    line-height: 1.38;
}
.chat li.p {
    align-self: flex-end;
    border-radius: 18px 18px 5px;
    background: #2547d9;
    color: #fff;
}
.keys {
    display: flex;
    justify-content: center;
    gap: 16px;
    padding: 6px 0 24px;
}
.keys span {
    display: grid;
    width: 44px;
    height: 44px;
    place-items: center;
    border-radius: 50%;
    background: #e3e8f7;
}
.keys .end {
    background: #e5484d;
    color: #fff;
}

aside {
    position: relative;
    z-index: 3;
    display: grid;
    width: clamp(184px, 14.6vw, 232px);
    justify-items: start;
    gap: 12px;
}
aside > .card,
.results {
    justify-self: stretch;
}
.before {
    margin-right: -20px;
    transform: translateY(-38px);
}
.after {
    margin-left: -20px;
    transform: translateY(46px);
}
.card {
    border-radius: 18px;
    background: #fff;
    box-shadow: 0 30px 56px -26px #000d;
    color: #0f1838;
}
.list {
    padding: 14px;
}
.file {
    display: flex;
    align-items: center;
    gap: 10px;
    padding-bottom: 10px;
    border-bottom: 1px solid #e8ecf6;
    color: #6a7490;
    font-size: 12.5px;
    line-height: 1.3;
}
.file > span:first-child {
    display: grid;
    width: 36px;
    height: 36px;
    flex: none;
    place-items: center;
    border-radius: 11px;
    background: #12805f;
    color: #fff;
}
.file b {
    display: block;
    color: #0f1838;
    font-size: 14.5px;
}
.list li {
    display: flex;
    align-items: center;
    gap: 9px;
    margin-top: 4px;
    padding: 6px 7px;
    border-radius: 11px;
    font-size: 13.5px;
    font-weight: 500;
    white-space: nowrap;
    transition: background-color 0.3s;
}
.list li.on {
    background: #e8eeff;
}
.list img {
    width: 28px;
    height: 28px;
    border-radius: 9px;
}
.list i {
    display: grid;
    width: 20px;
    height: 20px;
    flex: none;
    margin-left: auto;
    place-items: center;
    border-radius: 50%;
    color: #2547d9;
}
.list i.done {
    background: #17a884;
    color: #fff;
}
.meter {
    height: 5px;
    margin-top: 10px;
    overflow: hidden;
    border-radius: 5px;
    background: #e8ecf6;
}
.meter s {
    display: block;
    height: 100%;
    background: #2547d9;
    transition: width 0.6s;
}
.count {
    margin-top: 6px;
    color: #6a7490;
    font-size: 12px;
}

/* Room for all three is kept from the start, so the list never jumps as they arrive. */
.results {
    display: grid;
    min-height: 208px;
    align-content: start;
    gap: 8px;
}
.result {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 11px;
    border-radius: 15px;
}
.badge {
    display: grid;
    width: 38px;
    height: 38px;
    flex: none;
    place-items: center;
    border-radius: 12px;
    color: #fff;
}
.green .badge {
    background: #17a884;
}
.blue .badge {
    background: #2547d9;
}
.amber .badge {
    background: #e79a1c;
}
.result p {
    display: grid;
    min-width: 0;
    color: #6a7490;
    font-size: 12.5px;
    line-height: 1.35;
}
.result b {
    color: #0f1838;
    font-size: 14px;
}

/* Each new screen fades in. Nothing waits for the old one, so the phone is never left blank. */
.ringing,
.talking {
    animation: arrive 0.3s ease both;
}
@keyframes arrive {
    from {
        opacity: 0.4;
    }
}
.bubble-enter-active {
    transition:
        opacity 0.35s,
        transform 0.4s cubic-bezier(0.2, 0.9, 0.2, 1.15);
}
.bubble-enter-from {
    opacity: 0;
    transform: translateY(14px) scale(0.92);
}
.pop-enter-active {
    transition:
        opacity 0.4s,
        transform 0.55s cubic-bezier(0.2, 0.9, 0.2, 1.2);
}
.pop-enter-from {
    opacity: 0;
    transform: translateX(-50px) scale(0.85);
}
.pop-leave-active {
    display: none;
}

/* Not enough width for words and all three side by side: the words go on top. */
@media (max-width: 1100px) {
    .hero-grid {
        grid-template-columns: minmax(0, 1fr);
        justify-items: center;
        gap: 52px;
        text-align: center;
    }
    .words {
        display: grid;
        width: 100%;
        justify-items: center;
    }
    .stage {
        text-align: left;
    }
    .phone {
        height: 540px;
    }
    aside {
        width: 220px;
    }
}
@media (max-width: 720px) {
    .stage {
        flex-direction: column;
        gap: 22px;
    }
    .phone {
        height: 520px;
    }
    aside {
        width: min(320px, 100%);
        justify-items: center;
    }
    .before {
        display: none;
    }
    .after {
        margin-left: 0;
        transform: none;
    }
}
@media (prefers-reduced-motion: reduce) {
    .hero-grid * {
        animation: none !important;
        transition: none !important;
    }
}
</style>
