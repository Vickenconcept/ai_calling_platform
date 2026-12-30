<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import {
    BellRing,
    CalendarCheck,
    CircleAlert,
    Clock3,
    Phone,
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

const page = usePage();

/** Four moments of a working day, each a small moving picture. */
const root = ref<HTMLElement | null>(null);
const { t } = useScene(root, 12, 10);
const after = (s: number) => t.value >= s;

const rows = [
    ['Tunde Okafor', '0803 555 0121', faces.tunde, 'Answered', 'ok'],
    ['Grace Bello', '0802 555 0144', faces.grace, 'Talking', 'now'],
    ['David Romero', '0805 555 0187', faces.david, 'Ringing', 'ring'],
    ['Mei Lin', '0809 555', faces.mei, 'Fix number', 'bad'],
];
const visits = [
    { day: 0, top: 4, name: 'Grace', time: '09:00', tone: 'b', at: 1.4 },
    { day: 1, top: 38, name: 'Sam', time: '11:00', tone: 'g', at: 2.2 },
    { day: 2, top: 21, name: 'Tunde', time: '10:00', tone: 'y', at: 3 },
    { day: 3, top: 55, name: 'Mei', time: '12:00', tone: 'b', at: 3.8 },
    { day: 4, top: 4, name: 'David', time: '09:00', tone: 'g', at: 4.6 },
    { day: 0, top: 55, name: 'Zainab', time: '12:00', tone: 'y', at: 6 },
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
                <div class="screen sheet">
                    <p class="bar">
                        <span class="chip"
                            ><FileSpreadsheet
                                class="size-4"
                            />patients.csv</span
                        >
                        <span class="go" :class="{ press: t > 3 && t < 3.5 }"
                            ><Play class="size-3.5 fill-current" />{{
                                after(3.4) ? 'Calling' : 'Start'
                            }}</span
                        >
                    </p>
                    <p class="checked" :class="{ in: after(0.8) }">
                        <b>120 rows read</b><em class="ok">117 ready</em
                        ><em class="bad">3 to fix</em>
                    </p>
                    <p class="heads">
                        <span>Name</span><span>Phone</span><span>Status</span>
                    </p>
                    <div class="table">
                        <div
                            v-for="(
                                [name, phone, face, status, tone], i
                            ) in rows"
                            :key="name"
                            :class="{ in: after(1.2 + i * 0.4) }"
                        >
                            <span class="who"
                                ><img :src="face" alt="" /><b>{{
                                    name
                                }}</b></span
                            ><span class="num">{{ phone }}</span>
                            <em
                                :class="
                                    tone === 'bad' || after(3.6 + i * 0.6)
                                        ? tone
                                        : 'wait'
                                "
                                >{{
                                    tone === 'bad' || after(3.6 + i * 0.6)
                                        ? status
                                        : 'Waiting'
                                }}</em
                            >
                        </div>
                    </div>
                    <div class="progress">
                        <span
                            ><s
                                :style="{
                                    width: after(3.4)
                                        ? `${Math.min(62, (t - 3.4) * 10)}%`
                                        : '0%',
                                }" /></span
                        >Calls go out inside your calling hours
                    </div>
                </div>
            </div>
            <h3><i>1</i>Drop in your list, press Start</h3>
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
                <div class="mobile">
                    <span class="notch" />
                    <div class="ringer">
                        <p class="small">
                            <PhoneIncoming class="size-3.5" />{{
                                after(2.6) ? 'Answered by Ada' : 'Incoming call'
                            }}
                        </p>
                        <span class="caller">
                            <i v-if="!after(2.6)" /><i v-if="!after(2.6)" />
                            <img :src="faces.zainab" alt="" />
                        </span>
                        <p class="name">Zainab is calling back</p>
                        <p class="small">0807 ••• 0198</p>
                    </div>
                    <div class="recall" :class="{ in: after(2.8) }">
                        <p class="last">
                            <History class="size-3.5" />Last call, Tuesday
                        </p>
                        <p>Asked to move her visit to Friday</p>
                    </div>
                    <p class="memory" :class="{ in: after(4.2) }">
                        <img :src="faces.ada" alt="" />“Hello Zainab! Is this
                        about your visit on Friday?”
                    </p>
                    <span v-if="!after(2.6)" class="pick"
                        ><Phone class="size-5"
                    /></span>
                </div>
            </div>
            <h3><i>2</i>It remembers who is ringing back</h3>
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
                <div class="screen diary-screen">
                    <p class="bar">
                        <span class="chip"
                            ><CalendarCheck class="size-4" />Appointments</span
                        >
                        <span class="range">11 to 15 May</span>
                    </p>
                    <div class="week">
                        <span />
                        <div
                            v-for="(d, i) in [
                                'Mon',
                                'Tue',
                                'Wed',
                                'Thu',
                                'Fri',
                            ]"
                            :key="d"
                            :class="{ today: i === 0 }"
                        >
                            {{ d }}<b>{{ 11 + i }}</b>
                        </div>
                    </div>
                    <div class="hours">
                        <p>
                            <span v-for="h in [9, 10, 11, 12, 13]" :key="h"
                                >{{ h }}:00</span
                            >
                        </p>
                        <div class="grid">
                            <span
                                v-for="v in visits"
                                :key="v.name"
                                :class="[v.tone, { in: after(v.at) }]"
                                :style="{
                                    left: `calc(${v.day * 20}% + 3px)`,
                                    top: `${v.top}%`,
                                }"
                                ><b>{{ v.name }}</b
                                >{{ v.time }}</span
                            >
                        </div>
                    </div>
                    <p class="toast" :class="{ in: after(6.6) }">
                        <CalendarCheck class="size-4" /><span
                            ><b>Booked on a call just now</b>Zainab, Monday
                            12:00</span
                        >
                    </p>
                </div>
            </div>
            <h3><i>3</i>Agreed times fill your diary</h3>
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
                    <p class="from">
                        <span><Mail class="size-5" /></span>
                        <span
                            ><b>Your week in calls</b>{{ page.props.name }}, to
                            you</span
                        >
                        <time>Mon 08:00</time>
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
                    <div class="todo">
                        <p class="label">Do first</p>
                        <p :class="{ in: after(2.6) }">
                            <CircleAlert class="size-4 text-[#d1453b]" />Cut the
                            waiting time <em>6 people</em>
                        </p>
                        <p :class="{ in: after(3.3) }">
                            <Phone class="size-4 text-[#2547d9]" />Ring back
                            about insurance <em>4 people</em>
                        </p>
                        <p :class="{ in: after(4) }">
                            <UserRound class="size-4 text-[#17a884]" />Thank the
                            nurses <em>9 praised them</em>
                        </p>
                    </div>
                </div>
            </div>
            <h3><i>4</i>Monday brings the whole week</h3>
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
    display: flex;
    align-items: center;
    gap: 12px;
    margin-top: 22px;
    padding-inline: 22px;
    font-family: 'Bricolage Grotesque', 'Onest', sans-serif;
    font-size: 23px;
    font-weight: 700;
    letter-spacing: -0.02em;
    line-height: 1.2;
}
h3 i {
    display: grid;
    width: 30px;
    height: 30px;
    flex: none;
    place-items: center;
    border-radius: 50%;
    background: #2f5bea;
    color: #fff;
    font-family: 'Onest', sans-serif;
    font-size: 14px;
    font-style: normal;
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
    height: 420px;
    overflow: hidden;
    border-radius: 24px;
    color: #0f1838;
    font-size: 14px;
}
.list .art {
    background: #cfdcfb;
}
.back .art {
    background: #ffc145;
}
.diary .art {
    background: #bfe9de;
}
.mail .art {
    background: #0b1535;
}
.art em {
    font-style: normal;
}
.screen {
    position: absolute;
    top: 22px;
    right: 24px;
    bottom: 0;
    left: 24px;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    border-radius: 16px 16px 0 0;
    background: #fff;
    box-shadow: 0 30px 60px -34px #0b1535cc;
}
.bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 12px 16px;
    border-bottom: 1px solid #e8ecf6;
}
.chip {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-weight: 600;
}
.sheet .chip {
    color: #12805f;
}
.go {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 8px 18px;
    border-radius: 10px;
    background: #2547d9;
    color: #fff;
    font-weight: 500;
    transition: transform 0.18s;
}
.go.press {
    transform: scale(0.9);
}
.checked {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 10px 16px;
    background: #f6f8fd;
    opacity: 0;
    transition: opacity 0.4s;
}
.checked.in {
    opacity: 1;
}
.checked b {
    margin-right: auto;
}
.checked em,
.table em {
    padding: 3px 10px;
    border-radius: 20px;
    font-size: 12.5px;
    font-weight: 500;
    white-space: nowrap;
}
.ok {
    background: #dcf5ec;
    color: #0c6f57;
}
.bad {
    background: #fde3e1;
    color: #b4332b;
}
.now {
    background: #e0e8ff;
    color: #2547d9;
}
.ring {
    background: #ffefc9;
    color: #8a5a00;
}
.wait {
    background: #eef1f7;
    color: #7a84a0;
}
.heads,
.table > div {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 118px 92px;
    align-items: center;
    gap: 10px;
    padding-inline: 16px;
}
.heads {
    padding-block: 8px;
    border-bottom: 1px solid #e8ecf6;
    color: #8a93ad;
    font-size: 12px;
}
.table > div {
    padding-block: 9px;
    border-bottom: 1px solid #f0f2f9;
    opacity: 0;
    transform: translateY(14px);
    transition: 0.4s;
}
.table > div.in {
    opacity: 1;
    transform: none;
}
.table em {
    justify-self: start;
}
.who {
    display: flex;
    min-width: 0;
    align-items: center;
    gap: 10px;
    white-space: nowrap;
}
.who img {
    width: 30px;
    height: 30px;
    border-radius: 9px;
}
.num {
    color: #5a6480;
    font-variant-numeric: tabular-nums;
}
.progress {
    display: grid;
    gap: 7px;
    margin-top: auto;
    padding: 12px 16px 16px;
    color: #7a84a0;
    font-size: 12.5px;
}
.progress > span {
    height: 6px;
    overflow: hidden;
    border-radius: 6px;
    background: #e8ecf6;
}
.progress s {
    display: block;
    height: 100%;
    background: #2547d9;
    transition: width 0.3s linear;
}

.mobile {
    position: absolute;
    top: 20px;
    bottom: -34px;
    left: 50%;
    width: min(270px, 86%);
    padding: 8px 8px 42px;
    border-radius: 42px;
    background: linear-gradient(160deg, #46517a, #10162c 40%, #2a3358);
    box-shadow: 0 34px 60px -30px #0b1535;
    translate: -50% 0;
}
.notch {
    position: absolute;
    top: 17px;
    left: 50%;
    width: 76px;
    height: 20px;
    border-radius: 20px;
    background: #05081a;
    translate: -50% 0;
}
.ringer {
    display: grid;
    height: 100%;
    align-content: start;
    justify-items: center;
    padding: 46px 14px 0;
    border-radius: 35px;
    background: linear-gradient(#1d2f72, #0b1535);
    color: #fff;
}
.small {
    display: flex;
    align-items: center;
    gap: 6px;
    color: #aebbe6;
    font-size: 13px;
}
.caller {
    position: relative;
    display: grid;
    width: 92px;
    height: 92px;
    margin: 20px 0 12px;
}
.caller img {
    position: relative;
    width: 92px;
    height: 92px;
    border-radius: 50%;
}
.caller i {
    position: absolute;
    inset: 0;
    border: 2px solid #ffffff77;
    border-radius: 50%;
    animation: out 1.5s ease-out infinite;
}
.caller i + i {
    animation-delay: -0.75s;
}
@keyframes out {
    to {
        opacity: 0;
        transform: scale(1.7);
    }
}
.name {
    font-size: 17px;
    font-weight: 600;
}
.recall,
.memory {
    position: absolute;
    right: 18px;
    left: 18px;
    border-radius: 14px;
    background: #fff;
    opacity: 0;
    transform: translateY(16px);
    transition: 0.45s cubic-bezier(0.2, 0.8, 0.2, 1);
}
.recall.in,
.memory.in {
    opacity: 1;
    transform: none;
}
.recall {
    top: 262px;
    padding: 9px 12px;
    font-size: 13px;
    line-height: 1.35;
}
.last {
    display: flex;
    align-items: center;
    gap: 6px;
    color: #8a93ad;
    font-size: 11.5px;
}
.memory {
    top: 330px;
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 9px 12px 9px 9px;
    background: #2547d9;
    color: #fff;
    font-size: 13px;
    line-height: 1.35;
}
.memory img {
    width: 34px;
    height: 34px;
    border-radius: 50%;
}
.pick {
    position: absolute;
    bottom: 56px;
    left: 50%;
    display: grid;
    width: 48px;
    height: 48px;
    place-items: center;
    border-radius: 50%;
    background: #1fbf7a;
    color: #fff;
    translate: -50% 0;
    animation: shake 0.9s ease-in-out infinite;
}
@keyframes shake {
    25% {
        rotate: -14deg;
    }
    50% {
        rotate: 12deg;
    }
}

.range {
    color: #7a84a0;
}
.week,
.hours {
    display: grid;
    grid-template-columns: 46px repeat(5, 1fr);
}
.week {
    padding-block: 8px;
    border-bottom: 1px solid #e8ecf6;
    text-align: center;
}
.week div {
    color: #8a93ad;
    font-size: 12px;
}
.week b {
    display: block;
    color: #0f1838;
    font-size: 16px;
}
.week .today b {
    width: 28px;
    margin: 0 auto;
    border-radius: 50%;
    background: #2547d9;
    color: #fff;
}
.hours {
    flex: 1;
}
.hours p {
    display: grid;
    grid-template-rows: repeat(5, 1fr);
    padding-top: 6px;
    color: #9aa3bc;
    font-size: 11px;
    text-align: center;
}
.grid {
    position: relative;
    grid-column: 2 / -1;
    background:
        repeating-linear-gradient(90deg, #eef1f8 0 1px, #0000 1px 20%),
        repeating-linear-gradient(#eef1f8 0 1px, #0000 1px 20%);
}
.grid span {
    position: absolute;
    display: grid;
    width: calc(20% - 6px);
    height: 16%;
    align-content: center;
    padding: 0 7px;
    overflow: hidden;
    border-left: 3px solid;
    border-radius: 7px;
    font-size: 11.5px;
    line-height: 1.3;
    opacity: 0;
    transform: scale(0.6);
    transition: 0.45s cubic-bezier(0.2, 0.9, 0.2, 1.25);
}
.grid span b {
    font-size: 12.5px;
}
.grid span.in {
    opacity: 1;
    transform: none;
}
.b {
    border-color: #2547d9;
    background: #e0e8ff;
}
.g {
    border-color: #17a884;
    background: #d6f4ea;
}
.y {
    border-color: #e79a1c;
    background: #ffedc4;
}
.toast {
    position: absolute;
    right: 14px;
    bottom: 14px;
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 10px 16px 10px 12px;
    border-radius: 12px;
    background: #0b1535;
    color: #fff;
    font-size: 12.5px;
    line-height: 1.35;
    box-shadow: 0 18px 30px -16px #0b1535;
    opacity: 0;
    transform: translateY(20px);
    transition: 0.45s cubic-bezier(0.2, 0.9, 0.2, 1.15);
}
.toast.in {
    opacity: 1;
    transform: none;
}
.toast b {
    display: block;
    font-size: 13px;
}

.letter {
    position: absolute;
    top: 22px;
    right: 24px;
    bottom: 0;
    left: 24px;
    display: flex;
    flex-direction: column;
    gap: 14px;
    padding: 16px 18px;
    border-radius: 16px 16px 0 0;
    background: #fff;
}
.from {
    display: flex;
    align-items: center;
    gap: 11px;
    padding-bottom: 12px;
    border-bottom: 1px solid #e8ecf6;
    color: #8a93ad;
    font-size: 12px;
    line-height: 1.35;
}
.from > span:first-child {
    display: grid;
    width: 38px;
    height: 38px;
    flex: none;
    place-items: center;
    border-radius: 11px;
    background: #2547d9;
    color: #fff;
}
.from b {
    display: block;
    color: #0f1838;
    font-size: 15.5px;
}
.from time {
    align-self: flex-start;
    margin-left: auto;
    white-space: nowrap;
}
.figures {
    display: grid;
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
.todo {
    display: grid;
    gap: 6px;
}
.todo .label {
    color: #8a93ad;
    font-size: 12px;
}
.todo p:not(.label) {
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 8px 11px;
    border-radius: 10px;
    background: #f4f6fd;
    font-size: 13.5px;
    font-weight: 500;
    opacity: 0;
    transform: translateX(-12px);
    transition: 0.4s;
}
.todo p.in {
    opacity: 1 !important;
    transform: none !important;
}
.todo em {
    margin-left: auto;
    color: #8a93ad;
    font-size: 12px;
    font-weight: 400;
    white-space: nowrap;
}
@media (max-width: 1020px) {
    .scenes > li {
        grid-column: 1 / -1;
    }
}
@media (max-width: 620px) {
    .screen,
    .letter {
        right: 12px;
        left: 12px;
    }
    .heads,
    .table > div {
        grid-template-columns: minmax(0, 1fr) 88px;
        padding-inline: 12px;
    }
    .heads span:nth-child(2),
    .num {
        display: none;
    }
    .week,
    .hours {
        grid-template-columns: 34px repeat(5, 1fr);
    }
    .grid span {
        padding: 0 3px;
        border-left-width: 2px;
        font-size: 10px;
    }
    .grid span b {
        font-size: 10.5px;
    }
    .ring-chart {
        width: 92px;
        height: 92px;
    }
    .figures {
        gap: 12px;
    }
    .todo em {
        display: none;
    }
}
</style>
