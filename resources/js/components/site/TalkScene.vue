<script setup lang="ts">
import { Check, Mic, PhoneOff, Volume2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import { useScene } from '@/composables/useScene';
import { faces } from '@/lib/faces';

/** Four businesses, each with a call you can watch: two faces, what is being said, and what comes of it. */
const calls = [
    {
        key: 'Clinic',
        agent: 'Ada',
        face: faces.ada,
        person: 'Mrs Bello',
        other: faces.grace,
        tint: '#d9e2f7',
        warm: '#f4dfd5',
        talk: [
            [
                'a',
                'Hello Mrs Bello, this is Ada from Grace Clinic. Can you make it tomorrow at 9?',
            ],
            ['p', 'I will be travelling. Is Monday free?'],
            ['a', 'Monday at 9 is yours. Safe journey!'],
        ],
        done: ['Visit moved', 'Monday, 09:00'],
    },
    {
        key: 'School',
        agent: 'Emeka',
        face: faces.emeka,
        person: 'Mei L.',
        other: faces.mei,
        tint: '#efe0cd',
        warm: '#d8eadf',
        talk: [
            [
                'a',
                'Hi Mei, Emeka from Hillcrest School. You asked about a place in Year 4.',
            ],
            ['p', 'Yes! Can we come and see the school?'],
            ['a', 'Friday at 2 would be lovely. I will put down two of you.'],
        ],
        done: ['School visit', 'Friday, 14:00'],
    },
    {
        key: 'Shop',
        agent: 'Zainab',
        face: faces.zainab,
        person: 'David R.',
        other: faces.david,
        tint: '#fbe6b4',
        warm: '#d7e3ee',
        talk: [
            [
                'a',
                'Hi David, it is Zainab from Lekki Furniture. Your table is ready.',
            ],
            ['p', 'Great. Can you bring it on Saturday?'],
            [
                'a',
                'I will tell the delivery team, and they will confirm the time.',
            ],
        ],
        done: ['For your team', 'Confirm Saturday'],
    },
    {
        key: 'Church',
        agent: 'Funmi',
        face: faces.funmi,
        person: 'Brother Sam',
        other: faces.bello,
        tint: '#cfdcea',
        warm: '#e6dcf1',
        talk: [
            [
                'a',
                'Good evening Brother Sam, Funmi from Living Word. We missed you on Sunday.',
            ],
            ['p', 'Thank you. My mother is in hospital.'],
            ['a', 'I am so sorry. Would you like Pastor to call you?'],
        ],
        done: ['Needs a call', 'From the pastor'],
    },
];
const root = ref<HTMLElement | null>(null);
const { t, restart } = useScene(root, 13, 11);
const at = ref(0);
const call = computed(() => calls[at.value]);
const pick = (i: number) => {
    at.value = i;
    restart();
};
const turn = computed(() => (t.value < 3.4 ? 0 : t.value < 6.4 ? 1 : 2));
const talking = computed(() =>
    t.value > 9.4 ? null : call.value.talk[turn.value][0],
);
const finished = computed(() => t.value > 9.4);
const clock = computed(
    () => `0:${String(Math.round(t.value * 3.2) + 4).padStart(2, '0')}`,
);
</script>

<template>
    <div ref="root" class="scene">
        <div class="picks" role="group" aria-label="Choose a business">
            <button
                v-for="(c, i) in calls"
                :key="c.key"
                type="button"
                :aria-pressed="at === i"
                @click="pick(i)"
            >
                <img :src="c.face" alt="" :style="{ background: c.tint }" />
                <span
                    ><b>{{ c.key }}</b
                    >{{ c.agent }}</span
                >
            </button>
        </div>

        <div class="call">
            <div
                class="tile"
                :class="{ on: talking === 'a' }"
                :style="{ background: call.tint }"
            >
                <Transition name="fade" mode="out-in"
                    ><img :key="call.key" :src="call.face" alt=""
                /></Transition>
                <p>
                    <b>{{ call.agent }}</b> AI agent
                </p>
                <span class="beat" aria-hidden="true"
                    ><i v-for="n in 5" :key="n" :style="{ '--n': n }"
                /></span>
            </div>
            <div
                class="tile guest"
                :class="{ on: talking === 'p' }"
                :style="{ background: call.warm }"
            >
                <Transition name="fade" mode="out-in"
                    ><img :key="call.key" :src="call.other" alt=""
                /></Transition>
                <p>
                    <b>{{ call.person }}</b>
                </p>
                <span class="beat" aria-hidden="true"
                    ><i v-for="n in 5" :key="n" :style="{ '--n': n }"
                /></span>
            </div>

            <Transition name="up" mode="out-in">
                <p
                    v-if="!finished"
                    :key="call.key + turn"
                    class="caption"
                    :class="call.talk[turn][0]"
                >
                    {{ call.talk[turn][1] }}
                </p>
                <div v-else :key="call.key + 'done'" class="done">
                    <span><Check class="size-5" /></span>
                    <p>
                        {{ call.done[0] }}<b>{{ call.done[1] }}</b>
                    </p>
                </div>
            </Transition>

            <div class="keys" aria-hidden="true">
                <span class="time">{{ clock }}</span>
                <span><Mic class="size-4.5" /></span>
                <span><Volume2 class="size-4.5" /></span>
                <span class="end"><PhoneOff class="size-4.5" /></span>
            </div>
        </div>
    </div>
</template>

<style scoped>
.scene {
    display: grid;
    grid-template-columns: 15.5em minmax(0, 1fr);
    gap: 26px;
}
b {
    font-weight: 600;
}
.picks {
    display: grid;
    align-content: center;
    gap: 10px;
}
.picks button {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 10px;
    border-radius: 20px;
    text-align: left;
    transition:
        background-color 0.25s,
        box-shadow 0.25s;
}
.picks button:hover {
    background: #eef2fb;
}
.picks button[aria-pressed='true'] {
    background: #fff;
    box-shadow:
        0 0 0 2px #2547d9,
        0 18px 40px -24px #2547d9aa;
}
.picks img {
    width: 62px;
    height: 62px;
    border-radius: 14px;
    object-fit: cover;
}
.picks span {
    display: grid;
    color: #5a6480;
    font-size: 15px;
}
.picks b {
    color: #0f1838;
    font-size: 18px;
}
.call {
    position: relative;
    display: grid;
    height: clamp(420px, 41vw, 560px);
    grid-template-columns: 1fr 1fr;
    gap: 14px;
    padding: 14px 14px 92px;
    border-radius: 28px;
    background: #0b1535;
    color: #fff;
    box-shadow: 0 50px 100px -60px #0b1535;
}
.tile {
    position: relative;
    display: grid;
    overflow: hidden;
    align-items: end;
    border-radius: 18px;
    outline: 3px solid transparent;
    outline-offset: -3px;
    transition:
        outline-color 0.3s,
        background-color 0.5s;
}
.tile.on {
    outline-color: #5b8cff;
}
.guest.on {
    outline-color: #ffc145;
}
.tile img {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
    object-position: 50% 12%;
}
.tile p {
    position: absolute;
    top: 14px;
    left: 14px;
    padding: 6px 13px;
    border-radius: 10px;
    background: #0b1535d9;
    font-size: 15px;
}
.beat {
    position: absolute;
    top: 14px;
    right: 14px;
    display: flex;
    height: 34px;
    align-items: center;
    gap: 3px;
    padding: 0 11px;
    border-radius: 10px;
    background: #2f5bea;
    opacity: 0;
    transition: opacity 0.25s;
}
.guest .beat {
    background: #d98a00;
}
.on .beat {
    opacity: 1;
}
.beat i {
    width: 3px;
    height: 16px;
    border-radius: 3px;
    background: #fff;
    animation: beat 0.7s calc(var(--n) * -0.13s) ease-in-out infinite alternate;
}
@keyframes beat {
    from {
        transform: scaleY(0.25);
    }
}
.caption,
.done {
    position: absolute;
    bottom: 116px;
    left: 50%;
    width: max-content;
    max-width: min(88%, 33em);
    border-radius: 18px;
    background: #fff;
    box-shadow: 0 24px 60px -20px #0b1535b3;
    color: #0f1838;
    transform: translateX(-50%);
}
.caption {
    padding: 17px 24px 18px;
    font-size: clamp(17px, 1.55vw, 21px);
    font-weight: 500;
    letter-spacing: -0.015em;
    line-height: 1.35;
    text-align: center;
    text-wrap: balance;
}
.caption.p {
    background: #ffedc4;
}
.done {
    display: flex;
    align-items: center;
    gap: 15px;
    padding: 15px 26px 15px 16px;
    font-size: 16px;
}
.done span {
    display: grid;
    width: 46px;
    height: 46px;
    place-items: center;
    border-radius: 50%;
    background: #17a884;
    color: #fff;
}
.done b {
    display: block;
    font-size: 21px;
    letter-spacing: -0.02em;
}
.keys {
    position: absolute;
    right: 0;
    bottom: 22px;
    left: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 12px;
}
.keys span:not(.time) {
    display: grid;
    width: 48px;
    height: 48px;
    place-items: center;
    border-radius: 50%;
    background: #ffffff1f;
}
.keys .end {
    background: #e5484d !important;
}
.time {
    min-width: 3.4em;
    color: #b8c4e4;
    font-variant-numeric: tabular-nums;
}
.fade-enter-active,
.fade-leave-active {
    transition: opacity 0.25s;
}
.fade-enter-from,
.fade-leave-to {
    opacity: 0;
}
.up-enter-active,
.up-leave-active {
    transition:
        opacity 0.22s,
        transform 0.3s cubic-bezier(0.2, 0.8, 0.2, 1);
}
.up-enter-from {
    opacity: 0;
    transform: translate(-50%, 14px);
}
.up-leave-to {
    opacity: 0;
}
button:focus-visible {
    outline: 2px solid #2547d9;
    outline-offset: 3px;
}
@media (max-width: 1020px) {
    .scene {
        grid-template-columns: minmax(0, 1fr);
    }
    .picks {
        grid-template-columns: repeat(4, 1fr);
    }
    .picks button {
        display: grid;
        justify-items: center;
        gap: 6px;
        padding: 8px 4px;
        text-align: center;
    }
    .picks span {
        font-size: 13px;
    }
    .picks b {
        font-size: 15px;
    }
}
@media (max-width: 620px) {
    .call {
        height: 520px;
        grid-template-columns: 1fr;
        gap: 10px;
        padding: 10px 10px 82px;
        border-radius: 22px;
    }
    .caption,
    .done {
        bottom: 96px;
    }
    .caption {
        width: 88%;
        padding: 14px 16px;
    }
}
</style>
