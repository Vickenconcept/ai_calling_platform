<script setup lang="ts">
import {
    BellRing,
    CalendarCheck,
    Clock3,
    FileSpreadsheet,
    History,
    Mail,
    PhoneIncoming,
    Play,
    RotateCcw,
    ShieldCheck,
    TrendingUp,
    UserRound,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { useScene } from '@/composables/useScene';
import { smooth } from '@/lib/curve';
import { faces } from '@/lib/faces';

/** Four moments of a working day, each a small moving picture. */
const root = ref<HTMLElement | null>(null);
const { t } = useScene(root, 12, 10);
const after = (s: number) => t.value >= s;

const rows = [
    ['Tunde Okafor', '0803 555 0121', faces.tunde],
    ['Grace Bello', '0802 555 0144', faces.grace],
    ['David Romero', '0805 555 0187', faces.david],
    ['Mei Lin', '0809 555 0163', faces.mei],
];
const visits = [
    { day: 0, top: 8, name: 'Grace', face: faces.grace, tone: 'b', at: 2 },
    { day: 1, top: 46, name: 'Sam', face: faces.bello, tone: 'g', at: 3 },
    { day: 2, top: 20, name: 'Tunde', face: faces.tunde, tone: 'y', at: 4 },
    { day: 3, top: 58, name: 'Mei', face: faces.mei, tone: 'b', at: 5 },
    { day: 4, top: 12, name: 'David', face: faces.david, tone: 'g', at: 6 },
];
const trend = smooth([
    [0, 58],
    [44, 44],
    [88, 49],
    [132, 26],
    [176, 34],
    [220, 8],
]);
const rise = computed(() => Math.min(1, Math.max(0, (t.value - 1) / 2)));
</script>

<template>
    <ul ref="root" class="scenes">
        <li class="list" data-reveal>
            <div class="art" aria-hidden="true">
                <p class="file" :class="{ in: after(0.4) }">
                    <FileSpreadsheet class="size-6" />patients.csv
                </p>
                <div class="table">
                    <div
                        v-for="([name, phone, face], i) in rows"
                        :key="name"
                        :class="{ in: after(1.2 + i * 0.5) }"
                    >
                        <img :src="face" alt="" /><b>{{ name }}</b
                        ><span>{{ phone }}</span>
                    </div>
                </div>
                <span class="go" :class="{ press: t > 4.2 && t < 4.7 }"
                    ><Play class="size-4 fill-current" />{{
                        after(4.6) ? 'Calling 120 people' : 'Start'
                    }}</span
                >
            </div>
            <h3>Drop in your list, press Start</h3>
            <p class="about">
                Bring the spreadsheet you already have. Bad numbers are pointed
                out before a single call is made.
            </p>
            <ul class="facts">
                <li><ShieldCheck class="size-4" />Do-not-call respected</li>
                <li><RotateCcw class="size-4" />No answer is tried again</li>
            </ul>
        </li>

        <li class="back" data-reveal>
            <div class="art" aria-hidden="true">
                <span class="waves"><i /><i /><i /></span>
                <img :src="faces.zainab" alt="" />
                <p>
                    <PhoneIncoming class="size-5" /><b
                        >Zainab is calling back</b
                    >
                </p>
                <p class="memory" :class="{ in: after(2.5) }">
                    <img :src="faces.ada" alt="" />“Hello Zainab! Is this about
                    your visit on Friday?”
                </p>
            </div>
            <h3>It remembers who is ringing back</h3>
            <p class="about">
                The same agent picks up, knows the person and carries on from
                the first call.
            </p>
            <ul class="facts">
                <li><UserRound class="size-4" />Greets them by name</li>
                <li><History class="size-4" />Recalls what was said</li>
            </ul>
        </li>

        <li class="diary" data-reveal>
            <div class="art" aria-hidden="true">
                <div class="week">
                    <div
                        v-for="(d, i) in ['Mon', 'Tue', 'Wed', 'Thu', 'Fri']"
                        :key="d"
                    >
                        <b>{{ d }}</b><span>{{ 11 + i }}</span>
                    </div>
                </div>
                <div class="grid">
                    <span
                        v-for="v in visits"
                        :key="v.name"
                        :class="[v.tone, { in: after(v.at) }]"
                        :style="{
                            left: `calc(${v.day * 20}% + 5px)`,
                            top: `${v.top}%`,
                        }"
                        ><img :src="v.face" alt="" />{{ v.name }}</span
                    >
                </div>
            </div>
            <h3>Agreed times fill your diary</h3>
            <p class="about">
                Visits people agree to on the phone appear in Appointments,
                ready for your team.
            </p>
            <ul class="facts">
                <li><CalendarCheck class="size-4" />Moved or cancelled too</li>
                <li><BellRing class="size-4" />Tomorrow’s list by email</li>
            </ul>
        </li>

        <li class="mail" data-reveal>
            <div class="art" aria-hidden="true">
                <div class="letter">
                    <p>
                        <span><Mail class="size-5" /></span
                        ><b>Your week in calls</b>
                    </p>
                    <div class="figures">
                        <div class="ring-chart">
                            <svg viewBox="0 0 90 90">
                                <circle cx="45" cy="45" r="36" />
                                <circle
                                    cx="45"
                                    cy="45"
                                    r="36"
                                    class="done-part"
                                    pathLength="100"
                                    :style="{
                                        strokeDashoffset: 100 - 81 * rise,
                                    }"
                                />
                            </svg>
                            <p>
                                <b>{{ Math.round(81 * rise) }}%</b>answered
                            </p>
                        </div>
                        <div class="trend">
                            <p><b>412</b> calls <em>+18%</em></p>
                            <svg
                                viewBox="0 0 220 66"
                                preserveAspectRatio="none"
                                :style="{
                                    clipPath: `inset(-6px ${(1 - rise) * 100}% -6px 0)`,
                                }"
                            >
                                <defs>
                                    <linearGradient
                                        id="mail-fill"
                                        x2="0"
                                        y2="1"
                                    >
                                        <stop
                                            offset="0"
                                            stop-color="#2f5bea"
                                            stop-opacity=".3"
                                        />
                                        <stop
                                            offset="1"
                                            stop-color="#2f5bea"
                                            stop-opacity="0"
                                        />
                                    </linearGradient>
                                </defs>
                                <path
                                    :d="`${trend} L220,66 L0,66 Z`"
                                    fill="url(#mail-fill)"
                                />
                                <path :d="trend" class="curve" />
                            </svg>
                        </div>
                    </div>
                    <div class="tags">
                        <span class="r">Waiting time</span
                        ><span class="g">Kind nurses</span>
                    </div>
                </div>
            </div>
            <h3>Monday brings the whole week</h3>
            <p class="about">
                One email with what people complained about, what they liked and
                what to do first.
            </p>
            <ul class="facts">
                <li><TrendingUp class="size-4" />Compared with last week</li>
                <li><Clock3 class="size-4" />Urgent calls, within minutes</li>
            </ul>
        </li>
    </ul>
</template>

<style scoped>
.scenes {
    display: grid;
    grid-template-columns: repeat(12, 1fr);
    gap: 28px 22px;
}
.list,
.mail {
    grid-column: span 7;
}
.back,
.diary {
    grid-column: span 5;
}
.diary {
    grid-column: span 7;
}
.mail {
    grid-column: span 5;
}
b {
    font-weight: 600;
}
h3 {
    margin-top: 22px;
    padding-inline: 22px;
    font-size: 22px;
    font-weight: 600;
    letter-spacing: -0.025em;
}
.scenes > li {
    transition:
        transform 0.35s,
        box-shadow 0.35s;
    display: flex;
    flex-direction: column;
    padding: 10px 10px 22px;
    border-radius: 32px;
    background: #fff;
    box-shadow: 0 30px 60px -48px #0b153599;
}
.scenes > li:hover {
    transform: translateY(-6px);
    box-shadow: 0 44px 70px -46px #2547d9aa;
}
.about {
    margin-top: 6px;
    padding-inline: 22px;
    color: #58617a;
    line-height: 1.55;
}
.facts {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: auto;
    padding: 16px 22px 0;
}
.facts li {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 6px 13px 6px 11px;
    border-radius: 10px;
    background: #eef2fd;
    color: #2547d9;
    font-size: 14.5px;
    font-weight: 500;
}
.art {
    position: relative;
    height: 390px;
    overflow: hidden;
    border-radius: 24px;
    color: #0f1838;
}
.list .art {
    background: #cfdcfb;
}
.back .art {
    display: grid;
    align-content: center;
    justify-items: center;
    background: #ffc145;
}
.diary .art {
    background: #bfe9de;
}
.mail .art {
    background: #0b1535;
}

.file {
    position: absolute;
    top: 34px;
    left: 34px;
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 13px 20px 13px 15px;
    border-radius: 14px;
    background: #12805f;
    color: #fff;
    font-weight: 500;
    opacity: 0;
    transform: translate(-40px, -50px) rotate(-9deg);
    transition: 0.7s cubic-bezier(0.2, 0.9, 0.2, 1.1);
}
.file.in {
    opacity: 1;
    transform: rotate(-3deg);
}
.table {
    position: absolute;
    right: 34px;
    bottom: -6px;
    left: 34px;
    display: grid;
    padding: 12px 20px 26px;
    border-radius: 18px;
    background: #fff;
    box-shadow: 0 30px 60px -34px #0b1535cc;
}
.table div {
    display: grid;
    grid-template-columns: 44px 1fr auto;
    align-items: center;
    gap: 14px;
    padding-block: 9px;
    opacity: 0;
    transform: translateY(16px);
    transition: 0.45s;
}
.table div.in {
    opacity: 1;
    transform: none;
}
.table div + div {
    border-top: 1px solid #e6eaf4;
}
.table img {
    width: 40px;
    height: 40px;
    border-radius: 12px;
}
.table span {
    color: #5a6480;
    font-variant-numeric: tabular-nums;
}
.go {
    position: absolute;
    top: 34px;
    right: 34px;
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 13px 22px;
    border-radius: 14px;
    background: #2547d9;
    color: #fff;
    font-weight: 500;
    transition: transform 0.18s;
}
.go.press {
    transform: scale(0.92);
}

.back .art > img {
    position: relative;
    width: 168px;
    height: 168px;
    border: 6px solid #fff;
    border-radius: 50%;
    object-fit: cover;
}
.waves i {
    position: absolute;
    top: 142px;
    left: 50%;
    width: 168px;
    height: 168px;
    margin: -84px;
    border: 2px solid #fff;
    border-radius: 50%;
    animation: out 2.4s linear infinite;
}
.waves i:nth-child(2) {
    animation-delay: -0.8s;
}
.waves i:nth-child(3) {
    animation-delay: -1.6s;
}
@keyframes out {
    to {
        opacity: 0;
        transform: scale(2.3);
    }
}
.back p {
    position: relative;
    display: flex;
    align-items: center;
    gap: 9px;
    margin-top: 18px;
    font-size: 19px;
}
.back .memory {
    gap: 12px;
    margin: 14px 24px 0;
    padding: 11px 18px 11px 11px;
    border-radius: 16px;
    background: #fff;
    font-size: 16px;
    line-height: 1.35;
    opacity: 0;
    transform: translateY(18px);
    transition: 0.5s cubic-bezier(0.2, 0.8, 0.2, 1);
}
.memory.in {
    opacity: 1;
    transform: none;
}
.memory img {
    width: 42px;
    height: 42px;
    border-radius: 12px;
}

.week,
.grid {
    position: absolute;
    right: 30px;
    left: 30px;
}
.week {
    top: 30px;
    display: grid;
    grid-template-columns: repeat(5, 1fr);
    padding: 15px 0 13px;
    border-radius: 18px 18px 0 0;
    background: #fff;
    text-align: center;
}
.week span {
    display: block;
    color: #5a6480;
}
.grid {
    top: 102px;
    bottom: -10px;
    background:
        repeating-linear-gradient(90deg, #e3e8f3 0 1px, #0000 1px 20%),
        repeating-linear-gradient(#e3e8f3 0 1px, #0000 1px 56px), #fff;
}
.grid span {
    position: absolute;
    display: flex;
    width: calc(20% - 10px);
    height: 82px;
    align-items: center;
    gap: 9px;
    padding: 9px;
    border-radius: 13px;
    font-size: 15px;
    font-weight: 600;
    opacity: 0;
    transform: scale(0.6);
    transition: 0.45s cubic-bezier(0.2, 0.9, 0.2, 1.25);
}
.grid span.in {
    opacity: 1;
    transform: none;
}
.grid img {
    width: 36px;
    height: 36px;
    border-radius: 11px;
}
.b {
    background: #d5e0ff;
}
.g {
    background: #c4f0e4;
}
.y {
    background: #ffe3a1;
}

.letter {
    position: absolute;
    top: 48px;
    right: 44px;
    bottom: -24px;
    left: 44px;
    display: flex;
    flex-direction: column;
    gap: 20px;
    padding: 24px 26px 52px;
    border-radius: 20px;
    background: #fff;
}
.letter p {
    display: flex;
    align-items: center;
    gap: 13px;
    font-size: 19px;
}
.letter p span {
    display: grid;
    width: 44px;
    height: 44px;
    place-items: center;
    border-radius: 13px;
    background: #2547d9;
    color: #fff;
}
.figures {
    display: grid;
    flex: 1;
    grid-template-columns: auto minmax(0, 1fr);
    align-items: center;
    gap: 20px;
}
.ring-chart {
    position: relative;
    width: 116px;
    height: 116px;
}
.ring-chart svg {
    width: 100%;
    height: 100%;
    transform: rotate(-90deg);
}
.ring-chart circle {
    fill: none;
    stroke: #e8edfb;
    stroke-width: 9;
}
.ring-chart .done-part {
    stroke: #17a884;
    stroke-dasharray: 100;
    stroke-linecap: round;
}
.ring-chart p {
    position: absolute;
    inset: 0;
    display: grid;
    align-content: center;
    justify-items: center;
    color: #7a84a0;
    font-size: 12.5px;
    line-height: 1.2;
}
.ring-chart b {
    color: #0f1838;
    font-size: 23px;
    letter-spacing: -0.03em;
}
.trend p {
    margin-bottom: 8px;
    color: #5a6480;
    font-size: 14px;
}
.trend b {
    color: #0f1838;
    font-size: 26px;
    letter-spacing: -0.03em;
}
.trend em {
    margin-left: 6px;
    padding: 2px 8px;
    border-radius: 8px;
    background: #d9f5ec;
    color: #0c6f57;
    font-style: normal;
    font-weight: 500;
}
.trend svg {
    display: block;
    width: 100%;
    height: 82px;
    overflow: visible;
}
.curve {
    fill: none;
    stroke: #2f5bea;
    stroke-linecap: round;
    stroke-width: 3;
    vector-effect: non-scaling-stroke;
}
.tags {
    display: flex;
    flex-wrap: wrap;
    gap: 9px;
}
.tags span {
    padding: 6px 14px;
    border-radius: 10px;
    font-weight: 500;
}
.r {
    background: #fbd9d7;
}
@media (max-width: 1020px) {
    .scenes > li {
        grid-column: 1 / -1;
    }
}
@media (max-width: 620px) {
    .art {
        height: 350px;
    }
    .file,
    .go {
        top: 22px;
        padding: 10px 13px;
        font-size: 15px;
    }
    .file {
        left: 18px;
        font-size: 0;
    }
    .go {
        right: 18px;
    }
    .table {
        right: 18px;
        left: 18px;
        padding-inline: 14px;
        font-size: 15px;
    }
    .table div {
        gap: 8px;
    }
    .week,
    .grid {
        right: 14px;
        left: 14px;
    }
    .grid span {
        display: grid;
        height: 78px;
        justify-items: center;
        gap: 2px;
        padding: 6px 2px;
        font-size: 13px;
    }
    .letter {
        right: 16px;
        left: 16px;
        padding-inline: 18px;
    }
    .figures {
        gap: 12px;
    }
    .ring-chart {
        width: 92px;
        height: 92px;
    }
}
</style>
