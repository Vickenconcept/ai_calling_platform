<script setup lang="ts">
import {
    CalendarCheck,
    CalendarDays,
    CircleAlert,
    PhoneForwarded,
    PhoneIncoming,
    LayoutGrid,
    Megaphone,
    PhoneCall,
    Sparkles,
    Users,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { useScene } from '@/composables/useScene';
import { smooth } from '@/lib/curve';
import { faces } from '@/lib/faces';

/** The Command Center at work: the week fills in, then a question is typed and answered from the calls. */
const root = ref<HTMLElement | null>(null);
const { t } = useScene(root, 17, 15);
const grow = (from: number, time = 1.4) =>
    1 - (1 - Math.min(1, Math.max(0, (t.value - from) / time))) ** 3;
const count = (to: number, from = 0.3) => Math.round(to * grow(from));

const stats = computed(
    () =>
        [
            ['Calls', count(412), '+18%', PhoneCall],
            ['Answered', `${count(81)}%`, '+6%', PhoneIncoming],
            ['Appointments', count(64), '+22', CalendarCheck],
            ['Complaints', count(7), '-5', CircleAlert],
        ] as const,
);
const week = [38, 54, 49, 72, 66, 81, 92];
const before = [30, 36, 42, 40, 52, 58, 61];
const dayNames = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
const at = (values: number[]) =>
    values.map((v, i): [number, number] => [(i / 6) * 400, 108 - v]);
const line = smooth(at(week));
const lastLine = smooth(at(before));
// The marker walks along the week once the line is drawn.
const marker = computed(() =>
    t.value < 3 ? 6 : Math.floor((t.value - 3) / 1.4) % 7,
);
const spot = computed(() => ({
    left: `${(marker.value / 6) * 100}%`,
    top: `${((108 - week[marker.value]) / 112) * 100}%`,
}));
const topics = [
    { name: 'Waiting time', n: 6, face: faces.bello, color: '#f0716b' },
    { name: 'Insurance', n: 4, face: faces.tunde, color: '#ffb52e' },
    { name: 'Kind nurses', n: 9, face: faces.grace, color: '#22b893' },
];
const question = 'Why are people unhappy this week?';
const typed = computed(() =>
    question.slice(0, Math.max(0, Math.floor((t.value - 5) * 17))),
);
const thinking = computed(() => t.value > 7.4 && t.value < 8.6);
const answered = computed(() => t.value >= 8.6);
const menu = [
    [LayoutGrid, 'Dashboard'],
    [Sparkles, 'Command Center'],
    [CalendarDays, 'Appointments'],
    [Megaphone, 'Campaigns'],
    [Users, 'Contacts'],
    [PhoneForwarded, 'Calls'],
] as const;
const recent = [
    [faces.tunde, 'Tunde O.', 'Booked', 'book', '1:12'],
    [faces.grace, 'Grace B.', 'Callback', 'call', '0:48'],
    [faces.david, 'David R.', 'Interested', 'good', '2:05'],
    [faces.mei, 'Mei L.', 'No answer', 'none', '—'],
] as const;
</script>

<template>
    <div ref="root" class="window" aria-hidden="true">
        <aside>
            <p class="brand"><i />Your workspace</p>
            <span
                v-for="([icon, label], i) in menu"
                :key="label"
                :class="{ here: i === 1 }"
                ><component :is="icon" class="size-[1.15em]" />{{ label }}</span
            >
        </aside>
        <div class="main">
            <header>
                <b>Command Center</b>
                <span class="crew"
                    ><img :src="faces.funmi" alt="" /><img
                        :src="faces.david"
                        alt="" /><img :src="faces.mei" alt=""
                /></span>
                <span class="live"><i />3 calls live</span>
            </header>

            <div class="stats">
                <div v-for="[name, value, move, icon] in stats" :key="name">
                    <span
                        ><component :is="icon" class="size-[1.1em]" />{{
                            name
                        }}</span
                    ><b>{{ value }}</b
                    ><em>{{ move }}</em>
                </div>
            </div>

            <div class="row">
                <div class="panel chart">
                    <p class="title">
                        <b>Calls this week</b>
                        <span><i class="now" />This week</span>
                        <span><i class="was" />Last week</span>
                    </p>
                    <div class="plot">
                        <svg
                            viewBox="0 0 400 112"
                            preserveAspectRatio="none"
                            :style="{
                                clipPath: `inset(-12px ${(1 - grow(0.6, 2)) * 100}% -12px 0)`,
                            }"
                        >
                            <defs>
                                <linearGradient id="dash-fill" x2="0" y2="1">
                                    <stop
                                        offset="0"
                                        stop-color="#4f7bff"
                                        stop-opacity=".38"
                                    />
                                    <stop
                                        offset="1"
                                        stop-color="#4f7bff"
                                        stop-opacity="0"
                                    />
                                </linearGradient>
                                <linearGradient id="dash-line" x2="1" y2="0">
                                    <stop offset="0" stop-color="#2f5bea" />
                                    <stop offset="1" stop-color="#22c1a1" />
                                </linearGradient>
                            </defs>
                            <path
                                v-for="y in [20, 55, 90]"
                                :key="y"
                                class="rule"
                                :d="`M0,${y} H400`"
                            />
                            <path
                                :d="`${line} L400,112 L0,112 Z`"
                                fill="url(#dash-fill)"
                            />
                            <path class="was" :d="lastLine" />
                            <path class="stroke" :d="line" />
                        </svg>
                        <template v-if="t > 2.6">
                            <span class="guide" :style="{ left: spot.left }" />
                            <span class="dot" :style="spot" />
                            <span
                                class="tip"
                                :style="spot"
                                :class="{ end: marker > 4, start: marker < 2 }"
                                ><b>{{ week[marker] }}</b> calls ·
                                {{ dayNames[marker] }}</span
                            >
                        </template>
                    </div>
                    <div class="days">
                        <span v-for="d in dayNames" :key="d">{{ d }}</span>
                    </div>
                </div>
                <div class="panel topics">
                    <p><b>What came up</b></p>
                    <div v-for="(x, i) in topics" :key="x.name" class="topic">
                        <img :src="x.face" alt="" />
                        <div>
                            <span
                                >{{ x.name }}<b>{{ x.n }}</b></span
                            ><i
                                ><s
                                    :style="{
                                        width: `${(x.n / 9) * 100 * grow(1.6 + i * 0.35)}%`,
                                        background: x.color,
                                    }"
                            /></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="panel recent">
                <p><b>Latest calls</b><span>What happened on each one</span></p>
                <div
                    v-for="([face, who, outcome, tone, length], i) in recent"
                    :key="who"
                    class="line"
                    :class="{ in: t > 2.4 + i * 0.45 }"
                >
                    <img :src="face" alt="" /><b>{{ who }}</b
                    ><em :class="tone">{{ outcome }}</em
                    ><span>{{ length }}</span>
                </div>
            </div>

            <div class="panel ask" :class="{ awake: t > 5 }">
                <span class="spark"><Sparkles class="size-[1.2em]" /></span>
                <div>
                    <p class="q">
                        {{ typed || 'Ask your calls anything'
                        }}<i v-if="t > 5 && t < 7.4" />
                    </p>
                    <p v-if="thinking" class="dots"><i /><i /><i /></p>
                    <Transition name="pop">
                        <div v-if="answered" class="a">
                            <p>
                                Mostly <b>waiting time</b>. Six people, against
                                one last week. Three of them on Monday morning.
                            </p>
                            <span class="proof"
                                ><img :src="faces.bello" alt="" /><img
                                    :src="faces.zainab"
                                    alt=""
                                /><img :src="faces.emeka" alt="" />Hear the
                                calls</span
                            >
                        </div>
                    </Transition>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
/* Sized in em, so the whole window scales as one picture. */
.window {
    display: grid;
    overflow: hidden;
    grid-template-columns: 14em 1fr;
    border-radius: 1.6em;
    background: #f5f7fc;
    box-shadow:
        0 0 0 1px #0f18381a,
        0 4em 8em -4em #0b1535a6;
    color: #0f1838;
    font-size: clamp(12px, 1.13vw, 17px);
    line-height: 1.4;
}
b {
    font-weight: 600;
}
aside {
    display: grid;
    align-content: start;
    gap: 0.35em;
    padding: 1.4em 0.9em;
    background: #0b1535;
    color: #9aa8d0;
}
.brand {
    display: flex;
    align-items: center;
    gap: 0.6em;
    margin: 0 0.5em 1.1em;
    color: #fff;
    font-weight: 600;
}
.brand i {
    width: 1.5em;
    height: 1.5em;
    border-radius: 0.5em;
    background: #2f5bea;
}
aside span {
    display: flex;
    align-items: center;
    gap: 0.8em;
    padding: 0.65em 0.8em;
    border-radius: 0.8em;
}
aside .here {
    background: #2f5bea;
    color: #fff;
}
.main {
    display: grid;
    gap: 1.1em;
    padding: 1.5em 1.7em 1.7em;
}
header {
    display: flex;
    align-items: center;
    gap: 1em;
}
header b {
    margin-right: auto;
    font-size: 1.5em;
    letter-spacing: -0.03em;
}
.crew img,
.proof img {
    display: inline-block;
    width: 2.2em;
    height: 2.2em;
    margin-left: -0.6em;
    border: 2px solid #f5f7fc;
    border-radius: 50%;
    object-fit: cover;
}
.live {
    display: flex;
    align-items: center;
    gap: 0.5em;
    padding: 0.45em 0.95em;
    border-radius: 2em;
    background: #d9f5ec;
    color: #0c6f57;
    font-weight: 500;
}
.live i {
    width: 0.55em;
    height: 0.55em;
    border-radius: 50%;
    background: #17a884;
    animation: blink 1.4s infinite alternate;
}
@keyframes blink {
    to {
        opacity: 0.3;
    }
}
.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 1.1em;
}
.stats div,
.panel {
    border-radius: 1.2em;
    background: #fff;
    box-shadow: 0 0 0 1px #0f183812;
}
.stats div {
    display: grid;
    grid-template-columns: 1fr auto;
    align-items: end;
    padding: 1em 1.2em;
}
.stats span {
    display: flex;
    grid-column: 1 / -1;
    align-items: center;
    gap: 0.5em;
    color: #5a6480;
}
.stats svg {
    color: #2f5bea;
}
.recent > p {
    display: flex;
    justify-content: space-between;
    margin-bottom: 0.3em;
}
.recent > p span {
    color: #7a84a0;
    font-size: 0.9em;
}
.line {
    display: grid;
    grid-template-columns: 2.4em 1fr auto 3.2em;
    align-items: center;
    gap: 0.9em;
    padding: 0.55em 0;
    border-top: 1px solid #0f183812;
    opacity: 0;
    transform: translateY(0.5em);
    transition: 0.4s;
}
.line.in {
    opacity: 1;
    transform: none;
}
.line img {
    width: 2.4em;
    height: 2.4em;
    border-radius: 0.7em;
}
.line b {
    font-weight: 500;
}
.line em {
    padding: 0.2em 0.8em;
    border-radius: 2em;
    font-size: 0.9em;
    font-style: normal;
    font-weight: 500;
}
.line > span {
    color: #7a84a0;
    font-variant-numeric: tabular-nums;
    text-align: right;
}
.book {
    background: #d9f5ec;
    color: #0c6f57;
}
.call {
    background: #fff0cf;
    color: #8a5a00;
}
.good {
    background: #e6ecff;
    color: #2547d9;
}
.none {
    background: #eef0f6;
    color: #67718f;
}
.stats b {
    font-size: 2.1em;
    font-variant-numeric: tabular-nums;
    letter-spacing: -0.045em;
    line-height: 1.15;
}
.stats em {
    padding: 0.15em 0.6em;
    border-radius: 0.6em;
    background: #d9f5ec;
    color: #0c6f57;
    font-size: 0.9em;
    font-style: normal;
    font-weight: 500;
}
.row {
    display: grid;
    grid-template-columns: 1.45fr 1fr;
    gap: 1.1em;
}
.panel {
    padding: 1.2em 1.4em;
}
.title {
    display: flex;
    align-items: center;
    gap: 1.1em;
}
.title b {
    margin-right: auto;
}
.title span {
    display: flex;
    align-items: center;
    gap: 0.45em;
    color: #5a6480;
    font-size: 0.88em;
}
.title i {
    width: 0.7em;
    height: 0.7em;
    border-radius: 50%;
}
.title .now {
    background: #2f5bea;
}
.title .was {
    background: #b9c4e4;
}
.plot {
    position: relative;
    height: 9.4em;
    margin-top: 1.1em;
}
.plot svg {
    display: block;
    width: 100%;
    height: 100%;
    overflow: visible;
}
.plot path {
    vector-effect: non-scaling-stroke;
}
.rule {
    stroke: #e6eaf5;
    stroke-dasharray: 3 5;
}
.stroke {
    fill: none;
    stroke: url(#dash-line);
    stroke-linecap: round;
    stroke-width: 3.5;
}
.plot path.was {
    fill: none;
    stroke: #b9c4e4;
    stroke-dasharray: 5 6;
    stroke-width: 2;
}
.guide {
    position: absolute;
    top: 0;
    bottom: 0;
    width: 1px;
    background: linear-gradient(#2f5bea66, #2f5bea00);
    transition: left 0.6s cubic-bezier(0.4, 0, 0.2, 1);
}
.dot {
    position: absolute;
    width: 1em;
    height: 1em;
    margin: -0.5em;
    border: 0.24em solid #fff;
    border-radius: 50%;
    background: #2f5bea;
    box-shadow: 0 0 0 0.45em #2f5bea2e;
    transition:
        left 0.6s cubic-bezier(0.4, 0, 0.2, 1),
        top 0.6s cubic-bezier(0.4, 0, 0.2, 1);
}
.tip {
    position: absolute;
    padding: 0.35em 0.8em;
    border-radius: 0.7em;
    background: #0b1535;
    color: #fff;
    font-size: 0.88em;
    white-space: nowrap;
    transform: translate(-50%, -185%);
    transition:
        left 0.6s cubic-bezier(0.4, 0, 0.2, 1),
        top 0.6s cubic-bezier(0.4, 0, 0.2, 1);
}
.tip.end {
    transform: translate(-88%, -185%);
}
.tip.start {
    transform: translate(-12%, -185%);
}
.days {
    display: flex;
    justify-content: space-between;
    margin-top: 0.4em;
    color: #7a84a0;
    font-size: 0.88em;
}
.topic {
    display: flex;
    align-items: center;
    gap: 0.9em;
    margin-top: 0.95em;
}
.topic img {
    width: 2.7em;
    height: 2.7em;
    border-radius: 0.85em;
    object-fit: cover;
}
.topic div {
    flex: 1;
}
.topic span {
    display: flex;
    justify-content: space-between;
}
.topic i {
    display: block;
    height: 0.5em;
    margin-top: 0.35em;
    border-radius: 1em;
    background: #edf0f8;
}
.topic s {
    display: block;
    height: 100%;
    border-radius: 1em;
}
.ask {
    display: flex;
    min-height: 9.4em;
    gap: 1em;
    transition: box-shadow 0.4s;
}
.ask.awake {
    box-shadow:
        0 0 0 2px #2f5bea,
        0 1.4em 3em -1.8em #2f5bea;
}
.spark {
    display: grid;
    width: 2.7em;
    height: 2.7em;
    flex: none;
    place-items: center;
    border-radius: 0.85em;
    background: #2f5bea;
    color: #fff;
}
.q {
    padding-top: 0.35em;
    color: #5a6480;
    font-size: 1.12em;
}
.awake .q {
    color: #0f1838;
    font-weight: 500;
}
.q i {
    display: inline-block;
    width: 2px;
    height: 1.05em;
    margin-left: 2px;
    background: #2f5bea;
    vertical-align: -0.15em;
}
.dots {
    display: flex;
    gap: 0.35em;
    margin-top: 1em;
}
.dots i {
    width: 0.55em;
    height: 0.55em;
    border-radius: 50%;
    background: #a9b6d8;
    animation: blink 0.5s infinite alternate;
}
.dots i:nth-child(2) {
    animation-delay: 0.15s;
}
.dots i:nth-child(3) {
    animation-delay: 0.3s;
}
.a {
    margin-top: 0.6em;
    font-size: 1.12em;
}
.proof {
    display: inline-flex;
    align-items: center;
    margin-top: 0.7em;
    padding: 0.3em 1em 0.3em 0.9em;
    border-radius: 2em;
    background: #eaf0ff;
    color: #2547d9;
    font-size: 0.9em;
    font-weight: 500;
}
.proof img {
    border-color: #eaf0ff;
}
.proof img:last-of-type {
    margin-right: 0.6em;
}
.pop-enter-active {
    transition:
        opacity 0.4s,
        transform 0.45s cubic-bezier(0.2, 0.8, 0.2, 1);
}
.pop-enter-from {
    opacity: 0;
    transform: translateY(0.7em);
}
@media (max-width: 720px) {
    .window {
        grid-template-columns: 1fr;
        font-size: 13.5px;
    }
    aside {
        display: none;
    }
    .recent > p span,
    .line > span {
        display: none;
    }
    .line {
        grid-template-columns: 2.4em 1fr auto;
    }
    .main {
        padding: 1.1em;
    }
    .stats {
        grid-template-columns: 1fr 1fr;
    }
    .row {
        grid-template-columns: 1fr;
    }
    .crew {
        display: none;
    }
    .ask {
        min-height: 13em;
    }
}
</style>
