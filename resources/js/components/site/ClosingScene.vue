<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    CalendarCheck,
    Check,
    PhoneCall,
    Smile,
} from '@lucide/vue';
import PhoneBackdrop from '@/components/site/PhoneBackdrop.vue';
import { faces } from '@/lib/faces';

/** The last word: people around the invitation, with what calls bring back. */
defineProps<{ href: string; label: string; offer: string }>();
const ring = [
    { face: faces.tunde, x: 6, y: 14, size: 92, delay: 0 },
    { face: faces.grace, x: 17, y: 62, size: 68, delay: 1.3 },
    { face: faces.david, x: 4, y: 76, size: 56, delay: 2.1 },
    { face: faces.funmi, x: 19, y: 24, size: 52, delay: 0.7 },
    { face: faces.mei, x: 87, y: 16, size: 74, delay: 1.8 },
    { face: faces.emeka, x: 80, y: 66, size: 90, delay: 0.4 },
    { face: faces.zainab, x: 93, y: 56, size: 56, delay: 2.6 },
    { face: faces.bello, x: 76, y: 26, size: 52, delay: 1 },
];
const chips = [
    {
        icon: CalendarCheck,
        text: 'Visit booked, Friday 2pm',
        x: 7,
        y: 45,
        delay: 0.6,
    },
    { icon: Check, text: '120 reminders done', x: 78, y: 46, delay: 1.9 },
    { icon: Smile, text: '“Thank you for calling”', x: 70, y: 84, delay: 0.2 },
    { icon: PhoneCall, text: 'Ringing back now', x: 18, y: 87, delay: 2.4 },
];
</script>

<template>
    <section class="closing">
        <div class="glow" aria-hidden="true"><i /><i /><i /></div>
        <div class="grid" aria-hidden="true" />
        <PhoneBackdrop class="behind" />
        <div class="around" aria-hidden="true">
            <img
                v-for="p in ring"
                :key="p.face"
                :src="p.face"
                alt=""
                loading="lazy"
                :style="{
                    left: `${p.x}%`,
                    top: `${p.y}%`,
                    width: `${p.size}px`,
                    height: `${p.size}px`,
                    animationDelay: `${-p.delay}s`,
                }"
            />
            <span
                v-for="c in chips"
                :key="c.text"
                :style="{
                    left: `${c.x}%`,
                    top: `${c.y}%`,
                    animationDelay: `${-c.delay}s`,
                }"
                ><component :is="c.icon" class="size-4" />{{ c.text }}</span
            >
        </div>
        <div class="words" data-reveal>
            <h2>Let the first call be to you.</h2>
            <p>
                Make an agent, type your own number and hear it ring in a few
                minutes.
            </p>
            <Link :href="href" class="go"
                >{{ label }} <ArrowRight class="size-5"
            /></Link>
            <small>{{ offer }}</small>
        </div>
    </section>
</template>

<style scoped>
.closing {
    position: relative;
    display: grid;
    min-height: 640px;
    overflow: hidden;
    place-items: center;
    padding: 110px 22px;
    background: #0b1535;
    color: #fff;
    text-align: center;
}
.glow i {
    position: absolute;
    border-radius: 50%;
    filter: blur(90px);
    animation: drift 14s ease-in-out infinite alternate;
}
.glow i:nth-child(1) {
    top: -20%;
    left: 18%;
    width: 46vw;
    height: 46vw;
    background: #2f5bea;
    opacity: 0.75;
}
.glow i:nth-child(2) {
    right: -8%;
    bottom: -30%;
    width: 40vw;
    height: 40vw;
    background: #17a884;
    opacity: 0.45;
    animation-delay: -5s;
}
.glow i:nth-child(3) {
    bottom: -20%;
    left: -10%;
    width: 36vw;
    height: 36vw;
    background: #7b4fe0;
    opacity: 0.5;
    animation-delay: -9s;
}
@keyframes drift {
    to {
        transform: translate(7vw, 5vw) scale(1.18);
    }
}
.grid {
    position: absolute;
    inset: 0;
    background-image:
        linear-gradient(#ffffff0f 1px, #0000 1px),
        linear-gradient(90deg, #ffffff0f 1px, #0000 1px);
    background-size: 64px 64px;
    -webkit-mask: radial-gradient(circle at 50% 50%, #000, #0000 72%);
    mask: radial-gradient(circle at 50% 50%, #000, #0000 72%);
}
/* The phone turns behind the invitation, faint enough to read over. */
.closing .behind {
    right: auto;
    left: 50%;
    width: 300px;
    opacity: 0.3;
    translate: -50% -50%;
} /* Nothing to read on it here: the headline sits in front, so only the phone and its ringing show. */
.behind :deep(.small),
.behind :deep(.who),
.behind :deep(.answer),
.behind :deep(.caller img) {
    visibility: hidden;
}
.around img,
.around span {
    position: absolute;
    animation: float 6s ease-in-out infinite alternate;
}
.around img {
    border: 3px solid #ffffffd9;
    border-radius: 50%;
    box-shadow: 0 22px 44px -18px #000a;
}
.around span {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    padding: 11px 17px 11px 14px;
    border: 1px solid #ffffff2b;
    border-radius: 40px;
    background: #ffffff1a;
    backdrop-filter: blur(14px);
    font-size: 14.5px;
    font-weight: 500;
    white-space: nowrap;
}
@keyframes float {
    to {
        transform: translateY(-16px);
    }
}
.words {
    position: relative;
    display: grid;
    justify-items: center;
}
h2 {
    max-width: 11ch;
    font-family: 'Bricolage Grotesque', 'Onest', sans-serif;
    font-size: clamp(46px, 6.8vw, 98px);
    font-weight: 700;
    letter-spacing: -0.04em;
    line-height: 0.98;
    text-wrap: balance;
}
p {
    max-width: 40ch;
    margin-top: 22px;
    color: #c6d1f2;
    font-size: 19px;
    line-height: 1.5;
}
.go {
    display: inline-flex;
    min-height: 58px;
    align-items: center;
    gap: 10px;
    margin-top: 30px;
    padding: 0 30px;
    border-radius: 14px;
    background: #fff;
    box-shadow:
        0 0 0 6px #ffffff1f,
        0 24px 50px -18px #000b;
    color: #0b1535;
    font-weight: 600;
    transition:
        transform 0.2s,
        box-shadow 0.2s;
}
.go:hover {
    transform: translateY(-2px);
    box-shadow:
        0 0 0 9px #ffffff29,
        0 30px 60px -18px #000c;
}
.go svg {
    transition: transform 0.2s;
}
.go:hover svg {
    transform: translateX(4px);
}
small {
    margin-top: 18px;
    color: #9fadd6;
    font-size: 15px;
}
@media (max-width: 900px) {
    .closing {
        min-height: 0;
        padding-block: 190px 170px;
    }
    .closing .behind {
        width: 230px;
    }
    .around span,
    .around img:nth-child(2n) {
        display: none;
    }
    .around img {
        width: 58px !important;
        height: 58px !important;
    }
    .around img:nth-child(1) {
        top: 5% !important;
        left: 10% !important;
    }
    .around img:nth-child(3) {
        top: 82% !important;
        left: 16% !important;
    }
    .around img:nth-child(5) {
        top: 7% !important;
        left: 72% !important;
    }
    .around img:nth-child(7) {
        top: 84% !important;
        left: 66% !important;
    }
}
@media (prefers-reduced-motion: reduce) {
    .closing * {
        animation: none !important;
    }
}
</style>
