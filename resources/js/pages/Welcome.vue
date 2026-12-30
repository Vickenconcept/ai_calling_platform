<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    BadgeCheck,
    BarChart3,
    BookOpenText,
    Building2,
    CalendarDays,
    Car,
    Clock3,
    Dumbbell,
    GraduationCap,
    HardHat,
    HeartHandshake,
    Hospital,
    Landmark,
    Megaphone,
    Mic,
    PhoneCall,
    PhoneIncoming,
    Pill,
    Scale,
    Scissors,
    ShieldCheck,
    SlidersHorizontal,
    Smile,
    Store,
    Sun,
    Truck,
    Users,
    Utensils,
    Wallet,
    Wrench,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import AskAda from '@/components/site/AskAda.vue';
import ClosingScene from '@/components/site/ClosingScene.vue';
import ControlScene from '@/components/site/ControlScene.vue';
import DashboardScene from '@/components/site/DashboardScene.vue';
import DayScenes from '@/components/site/DayScenes.vue';
import HeroBackdrop from '@/components/site/HeroBackdrop.vue';
import HeroFlow from '@/components/site/HeroFlow.vue';
import PlanCards from '@/components/site/PlanCards.vue';
import PremiumFooter from '@/components/site/PremiumFooter.vue';
import SectionHead from '@/components/site/SectionHead.vue';
import TalkScene from '@/components/site/TalkScene.vue';
import { useReveal } from '@/composables/useReveal';
import type { PlanOffer } from '@/lib/plans';
import { dashboard, home, login, register } from '@/routes';

const props = defineProps<{
    trial: { days: number; minutes: number };
    pricePerMinuteCents: number;
    plans: PlanOffer[];
    payWith: string[];
    industries: string[];
    supportEmail: string | null;
}>();
const site = ref<HTMLElement | null>(null);
useReveal(site);

const page = usePage();
// An icon for each line of work, matched on a word in its name.
const trades = computed(() => {
    const icons = [
        ['clinic', Hospital],
        ['dental', Smile],
        ['pharmacy', Pill],
        ['school', GraduationCap],
        ['estate', Building2],
        ['construction', HardHat],
        ['repairs', Wrench],
        ['solar', Sun],
        ['car', Car],
        ['restaurant', Utensils],
        ['salon', Scissors],
        ['gym', Dumbbell],
        ['law', Scale],
        ['lending', Landmark],
        ['insurance', ShieldCheck],
        ['shop', Store],
        ['delivery', Truck],
        ['events', CalendarDays],
        ['recruitment', Users],
        ['church', HeartHandshake],
    ] as const;

    return props.industries.map((name) => ({
        name,
        icon:
            icons.find(([word]) =>
                new RegExp(`\\b${word}`, 'i').test(name),
            )?.[1] ?? Megaphone,
    }));
});
const inCall = [
    [Mic, 'Speaks and listens in real time'],
    [BookOpenText, 'Answers from what you told it'],
    [CalendarDays, 'Agrees days and times'],
    [PhoneIncoming, 'Takes calls back'],
] as const;
const included = [
    'An AI agent in your business name',
    'The words and summary of every call',
    'Appointments agreed on the phone',
    'Complaints and questions, found for you',
    'A do-not-call list that is always respected',
    'A weekly report by email',
];
const app = computed(() =>
    page.props.currentTeam ? dashboard(page.props.currentTeam.slug).url : null,
);
const start = computed(() => app.value ?? register().url);
const startLabel = computed(() =>
    app.value ? 'Open dashboard' : 'Start free',
);
const offer = computed(() =>
    props.trial.days
        ? `${props.trial.days} ${props.trial.days === 1 ? 'day' : 'days'} free${props.trial.minutes ? ` with ${props.trial.minutes} call minutes` : ''}. No card needed.`
        : 'No card needed to look around.',
);

// The bar belongs to the dark opening and turns white after it.
const scrolled = ref(false);
const hero = ref<HTMLElement | null>(null);
const onScroll = () =>
    (scrolled.value = window.scrollY > (hero.value?.offsetHeight ?? 700) - 80);
onMounted(() => {
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
});
onBeforeUnmount(() => window.removeEventListener('scroll', onScroll));

const questions = [
    {
        ask: 'Do you sound like a robot?',
        answer: 'Judge for yourself. Type your own number after you sign up, and I will ring you. If anyone asks, I always say I am an AI.',
    },
    {
        ask: 'What if you do not know the answer?',
        answer: 'I say so. I write the question down for your team and never make one up.',
    },
    {
        ask: 'Do I need a phone number?',
        answer: 'No. You can call from our lines on the first day, and get a number of your own later.',
    },
    {
        ask: 'Which accents do you speak?',
        answer: 'Nigerian, British, American and more. You hear them first, then choose.',
    },
    {
        ask: 'What if my credit runs out?',
        answer: 'I wait. No bill arrives, and I carry on where I stopped once you top up.',
    },
];
const minutes = ref(200);
const cost = computed(
    () => `$${((minutes.value * props.pricePerMinuteCents) / 100).toFixed(2)}`,
);
</script>

<template>
    <Head title="AI agents that make your calls" />
    <div ref="site" class="site">
        <header class="top" :class="{ solid: scrolled }">
            <Link :href="home()" class="logo">
                <span><AppLogoIcon class="size-6" /></span>{{ page.props.name }}
            </Link>
            <nav class="links" aria-label="On this page">
                <a href="#talks">See a call</a>
                <a href="#learns">What you learn</a>
                <a href="#control">Control</a>
                <a href="#price">Price</a>
            </nav>
            <div class="actions">
                <Link v-if="!app" :href="login()" class="btn plain"
                    >Log in</Link
                >
                <Link :href="start" class="btn main">{{ startLabel }}</Link>
            </div>
        </header>

        <main>
            <section ref="hero" class="hero" aria-labelledby="title">
                <HeroBackdrop />
                <HeroFlow class="wrap">
                    <p class="tag">
                        <span><PhoneCall class="size-3.5" /></span>AI phone
                        calls for your business
                    </p>
                    <h1 id="title">
                        <span>An AI that phones</span>
                        <span>your customers</span>
                        <em>for you.</em>
                    </h1>
                    <p class="lede">
                        Give it your list. It rings everyone, talks like a
                        person, and tells you who said yes and who needs you.
                    </p>
                    <div class="row opening">
                        <Link :href="start" class="btn big light"
                            >{{ startLabel }} <ArrowRight class="size-4.5"
                        /></Link>
                        <a href="#talks" class="btn big line">Watch a call</a>
                    </div>
                    <small>{{ offer }}</small>
                </HeroFlow>
            </section>

            <section id="talks" class="band mist">
                <div class="wrap">
                    <SectionHead
                        :icon="PhoneCall"
                        eyebrow="On the call"
                        title="Watch it take"
                        accent="a call."
                        text="Pick a business and listen in. The agent says who is calling, hears the answer and writes down what was agreed."
                    />
                    <div data-reveal><TalkScene /></div>
                    <ul class="incall">
                        <li v-for="[icon, label] in inCall" :key="label">
                            <span><component :is="icon" class="size-5" /></span
                            >{{ label }}
                        </li>
                    </ul>
                    <p class="ready">Ready-written for your line of work</p>
                    <div class="trades" role="group" aria-label="Lines of work">
                        <span v-for="t in trades" :key="t.name"
                            ><component :is="t.icon" class="size-4" />{{
                                t.name
                            }}</span
                        >
                    </div>
                </div>
            </section>

            <section id="learns" class="band ink stagelit">
                <div class="wrap">
                    <SectionHead
                        dark
                        :icon="BarChart3"
                        eyebrow="Command Center"
                        title="Every call read."
                        accent="Every pattern found."
                        text="Calls are read for complaints, requests and questions nobody could answer, then counted against last week. Ask in plain words and hear the calls behind the answer."
                    />
                    <div data-reveal><DashboardScene /></div>
                </div>
            </section>

            <section class="band tight">
                <div class="wrap">
                    <SectionHead
                        :icon="Clock3"
                        eyebrow="From list to report"
                        title="Your day,"
                        accent="minus the phone."
                        text="Add the people once. Calling, calling back, booking and reporting happen on their own, inside the hours you choose."
                    />
                    <DayScenes />
                </div>
            </section>

            <section id="control" class="band ink stagelit">
                <div class="wrap">
                    <SectionHead
                        dark
                        :icon="SlidersHorizontal"
                        eyebrow="You stay in charge"
                        title="It speaks for you."
                        accent="You hold the switch."
                        text="A machine that rings your customers has to behave, so the rules are built in."
                    />
                    <div data-reveal><ControlScene /></div>
                </div>
            </section>

            <section id="price" class="band mist">
                <div class="wrap">
                    <template v-if="plans.length">
                        <SectionHead
                            :icon="Wallet"
                            eyebrow="Simple pricing"
                            title="Pick a plan."
                            accent="Start calling."
                            text="Every plan comes with call credit each month. Need more? Add extra credit any time, and stop whenever you like."
                        />
                        <div data-reveal>
                            <PlanCards
                                :plans="plans"
                                :href="start"
                                :label="startLabel"
                            />
                        </div>
                    </template>
                    <SectionHead
                        v-else
                        :icon="Wallet"
                        eyebrow="Simple pricing"
                        title="Pay for talking."
                        accent="Nothing else."
                        :text="`$${(pricePerMinuteCents / 100).toFixed(2)} for each minute started. No monthly plan, and a call nobody answers costs nothing.`"
                    />
                    <div v-if="!plans.length" class="pricing" data-reveal>
                        <div class="sum">
                            <label for="minutes"
                                ><span>Minutes on the phone</span
                                ><b>{{
                                    minutes.toLocaleString('en')
                                }}</b></label
                            >
                            <input
                                id="minutes"
                                v-model.number="minutes"
                                type="range"
                                min="20"
                                max="2000"
                                step="20"
                                :style="{
                                    '--at': `${((minutes - 20) / 1980) * 100}%`,
                                }"
                            />
                            <p class="total">{{ cost }}</p>
                            <p class="about">
                                About
                                {{
                                    Math.round(minutes / 2).toLocaleString('en')
                                }}
                                calls of two minutes.
                            </p>
                            <Link :href="start" class="btn big solid-btn"
                                >{{ startLabel }} <ArrowRight class="size-4.5"
                            /></Link>
                            <p v-if="payWith.length" class="pay">
                                <ShieldCheck class="size-4" />Top up by card
                                with {{ payWith.join(' or ') }}
                            </p>
                        </div>
                        <div class="included">
                            <h3>Every account includes</h3>
                            <ul>
                                <li v-for="item in included" :key="item">
                                    <BadgeCheck class="size-5" />{{ item }}
                                </li>
                            </ul>
                            <p>
                                A number of your own costs extra each month. You
                                do not need one to begin.
                            </p>
                        </div>
                    </div>
                </div>
            </section>

            <section class="band tight">
                <div class="wrap"><AskAda :questions="questions" /></div>
            </section>

            <ClosingScene :href="start" :label="startLabel" :offer="offer" />
        </main>

        <PremiumFooter :support-email="supportEmail" :pay-with="payWith" />
    </div>
</template>

<style scoped>
.site {
    --ink: #0b1535;
    --text: #10162a;
    --soft: #58617a;
    --line: #e2e6ef;
    --mist: #e8eefc;
    --blue: #2547d9;
    --gutter: max(22px, calc((100vw - 1240px) / 2));
    background: #f3f6fd;
    color: var(--text);
    color-scheme: light;
    font-size: 17px;
    line-height: 1.6;
    -webkit-font-smoothing: antialiased;
    overflow-x: clip;
}
.wrap {
    padding-inline: var(--gutter);
}
h1,
h2,
.included h3 {
    font-family: 'Bricolage Grotesque', 'Onest', sans-serif;
    font-weight: 700;
    letter-spacing: -0.032em;
    text-wrap: balance;
}
h1 {
    font-size: clamp(38px, min(3.9vw, 8.2svh), 66px);
    line-height: 1.02;
}
h2 {
    font-size: clamp(34px, 4.3vw, 60px);
    line-height: 1.05;
}
a:focus-visible,
button:focus-visible,
input:focus-visible {
    outline: 2px solid #6d93ff;
    outline-offset: 3px;
}

.btn {
    display: inline-flex;
    min-height: 42px;
    align-items: center;
    gap: 9px;
    padding: 0 18px;
    border-radius: 10px;
    font-size: 15px;
    font-weight: 500;
    white-space: nowrap;
    transition:
        background-color 0.18s,
        border-color 0.18s,
        color 0.18s;
}
.big {
    min-height: 54px;
    padding: 0 24px;
    font-size: 16.5px;
}
.light {
    background: #fff;
    color: var(--text);
}
.light:hover {
    background: #dce4fa;
}
.line {
    border: 1px solid #ffffff4d;
    color: #fff;
}
.line:hover {
    border-color: #fff;
}
.row {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
}

.top {
    position: sticky;
    z-index: 30;
    top: 0;
    display: grid;
    height: 72px;
    grid-template-columns: 1fr auto 1fr;
    align-items: center;
    gap: 20px;
    padding-inline: var(--gutter);
    background: var(--ink);
    color: #fff;
    transition:
        background-color 0.25s,
        color 0.25s,
        box-shadow 0.25s;
}
.top.solid {
    background: #fff;
    box-shadow: 0 1px 0 var(--line);
    color: var(--text);
}
.logo {
    display: flex;
    min-width: 0;
    align-items: center;
    gap: 11px;
    font-weight: 600;
    letter-spacing: -0.02em;
    white-space: nowrap;
}
.logo span {
    display: grid;
    width: 36px;
    height: 36px;
    flex: none;
    place-items: center;
    border-radius: 10px;
    background: var(--blue);
    color: #fff;
}
.links {
    display: flex;
    gap: 34px;
    font-size: 15px;
}
.links a {
    padding: 10px 0;
    opacity: 0.85;
}
.links a:hover {
    opacity: 1;
    text-decoration: underline;
    text-underline-offset: 6px;
}
.actions {
    display: flex;
    justify-content: flex-end;
    gap: 6px;
}
.plain:hover {
    background: #8896b82e;
}
.main {
    background: #fff;
    color: var(--text);
}
.solid .main {
    background: var(--blue);
    color: #fff;
}
.solid .main:hover {
    background: #1b38b8;
}

.hero > .wrap {
    position: relative;
}
.hero {
    position: relative;
    display: grid;
    min-height: min(100svh, 900px);
    margin-top: -72px;
    /* Clear of the menu bar, which lies over the top of this section. */
    padding-block: 128px 40px;
    align-items: center;
    background:
        radial-gradient(44% 58% at 76% 52%, #2f5bea66, #2f5bea00),
        radial-gradient(40% 30% at 10% 16%, #7b4fe038, #7b4fe000),
        radial-gradient(36% 30% at 36% 96%, #17a88424, #17a88400), var(--ink);
    color: #fff;
}
.tag {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    padding: 5px 16px 5px 6px;
    border: 1px solid #ffffff24;
    border-radius: 40px;
    background: #ffffff10;
    color: #d5defa;
    font-size: 14.5px;
    font-weight: 500;
}
.tag span {
    display: grid;
    width: 26px;
    height: 26px;
    place-items: center;
    border-radius: 50%;
    background: #2f5bea;
    color: #fff;
}
h1 span,
h1 em {
    display: block;
    width: max-content;
    max-width: 100%;
}
h1 em {
    background: linear-gradient(90deg, #7ea2ff, #6fe0b8);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
    font-style: normal;
}
/* Three lines, always: the size follows the width of the column the words sit in. */
.hero h1 {
    margin-top: clamp(14px, 2.6svh, 24px);
    font-size: min(11.4cqw, 9svh, 72px);
}
.lede {
    max-width: 48ch;
    margin-top: clamp(12px, 2.4svh, 22px);
    color: #cdd7f0;
    font-size: 19px;
    line-height: 1.55;
}
.opening {
    margin-top: clamp(18px, 3.6svh, 32px);
}
small {
    display: block;
    margin-top: 14px;
    color: #9aa8cc;
    font-size: 15px;
}

.band {
    padding-block: clamp(84px, 10vw, 152px);
    scroll-margin-top: 72px;
}
.mist {
    background: var(--mist);
}
.ink {
    background: var(--ink);
    color: #fff;
}
.stagelit {
    background:
        radial-gradient(56% 38% at 50% 46%, #2f5bea4d, #2f5bea00),
        radial-gradient(34% 26% at 8% 14%, #7b4fe033, #7b4fe000),
        radial-gradient(34% 26% at 92% 80%, #17a88429, #17a88400), var(--ink);
}
.split {
    display: grid;
    grid-template-columns: 1fr 1.25fr;
    align-items: center;
    gap: clamp(36px, 6vw, 96px);
}
.intro p {
    max-width: 48ch;
    color: var(--soft);
    font-size: 18px;
}
.intro p {
    margin-top: 24px;
}
.tight {
    padding-top: 0;
}
.mist + .tight,
section:not(.mist) + .tight {
    padding-top: clamp(84px, 10vw, 152px);
}
.incall {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 14px;
    margin-top: 26px;
}
.incall li {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 14px 16px;
    border-radius: 18px;
    background: #fff;
    font-size: 15.5px;
    font-weight: 500;
    line-height: 1.35;
}
.incall span {
    display: grid;
    width: 42px;
    height: 42px;
    flex: none;
    place-items: center;
    border-radius: 13px;
    background: #e6ecff;
    color: var(--blue);
}
.ready {
    margin-top: clamp(44px, 5vw, 72px);
    color: var(--soft);
    text-align: center;
}
.trades {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 9px;
    margin-top: 20px;
}
.trades span {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    padding: 9px 17px 9px 13px;
    border-radius: 12px;
    background: #fff;
    box-shadow: 0 0 0 1px #0f18380d;
    color: #2b3454;
    font-size: 15.5px;
}
.trades svg {
    color: var(--blue);
}
.pricing {
    display: grid;
    overflow: hidden;
    grid-template-columns: 1.15fr 1fr;
    border-radius: 28px;
    background: #fff;
    box-shadow: 0 40px 80px -56px #0b153580;
}
.sum {
    padding: clamp(28px, 4vw, 52px);
}
.sum label {
    display: flex;
    justify-content: space-between;
    font-size: 18px;
}
.sum input {
    width: 100%;
    height: 30px;
    margin-top: 16px;
    appearance: none;
    background: linear-gradient(90deg, var(--blue) var(--at), #cfd7e8 var(--at))
        center / 100% 6px no-repeat;
    border-radius: 9px;
    cursor: pointer;
}
.sum input::-webkit-slider-thumb {
    width: 28px;
    height: 28px;
    appearance: none;
    border: 3px solid #fff;
    border-radius: 50%;
    background: var(--blue);
    box-shadow: 0 3px 12px #10162a4d;
}
.sum input::-moz-range-thumb {
    width: 22px;
    height: 22px;
    border: 3px solid #fff;
    border-radius: 50%;
    background: var(--blue);
}
.total {
    margin-top: 26px;
    font-size: clamp(60px, 7.4vw, 108px);
    font-variant-numeric: tabular-nums;
    font-weight: 600;
    letter-spacing: -0.055em;
    line-height: 1;
}
.about {
    margin-top: 12px;
    color: var(--soft);
}
.solid-btn {
    margin-top: 28px;
    background: var(--blue);
    color: #fff;
}
.solid-btn:hover {
    background: #1b38b8;
}
.pay {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-top: 14px;
    color: var(--soft);
    font-size: 15px;
}
.included {
    display: flex;
    flex-direction: column;
    padding: clamp(28px, 4vw, 52px);
    background: var(--ink);
    color: #fff;
}
.included h3 {
    font-size: 22px;
    font-weight: 600;
    letter-spacing: -0.02em;
}
.included ul {
    display: grid;
    gap: 15px;
    margin-top: 26px;
}
.included li {
    display: flex;
    gap: 13px;
    align-items: flex-start;
    line-height: 1.45;
}
.included li svg {
    flex: none;
    margin-top: 2px;
    color: #6fe0b8;
}
.included > p {
    margin-top: auto;
    padding-top: 26px;
    color: #a9b6d8;
    font-size: 15px;
}

@media (max-width: 1020px) {
    .incall {
        grid-template-columns: 1fr 1fr;
    }
    .links {
        display: none;
    }
    .top {
        grid-template-columns: 1fr auto;
    }
    .pricing {
        grid-template-columns: minmax(0, 1fr);
    }
}
@media (max-width: 620px) {
    .hero .opening {
        justify-self: stretch;
        justify-content: center;
    }
    .incall {
        grid-template-columns: 1fr;
    }
    .logo {
        font-size: 15px;
    }
    .actions .plain {
        padding: 0 10px;
    }
    .opening .row .btn {
        flex: 1;
        justify-content: center;
    }
}
@media (prefers-reduced-motion: reduce) {
    .site * {
        transition: none !important;
        animation: none !important;
    }
}
</style>

<style>
/* Rising into view. Only once scripts have said so, see useReveal. */
.site.motion [data-reveal] {
    opacity: 0;
    translate: 0 34px;
    transition:
        opacity 0.7s ease,
        translate 0.8s cubic-bezier(0.2, 0.8, 0.2, 1),
        transform 0.35s,
        box-shadow 0.35s;
}
.site.motion [data-reveal].shown {
    opacity: 1;
    translate: 0 0;
}
/* Soft colour behind the light sections, so none of them looks empty. */
.site .band.mist,
.site .band.tight {
    position: relative;
    isolation: isolate;
    overflow: hidden;
}
.site .band.mist::before,
.site .band.mist::after,
.site .band.tight::before {
    position: absolute;
    z-index: -1;
    width: 520px;
    height: 520px;
    border-radius: 50%;
    background: radial-gradient(closest-side, #4f7bff2e, #4f7bff00);
    content: '';
    pointer-events: none;
    animation: site-drift 13s ease-in-out infinite alternate;
}
.site .band.mist::before {
    top: -80px;
    left: -160px;
}
.site .band.mist::after {
    right: -150px;
    bottom: -100px;
    background: radial-gradient(closest-side, #22c1a12b, #22c1a100);
    animation-delay: -6s;
}
.site .band.tight::before {
    top: 12%;
    right: -200px;
    background: radial-gradient(closest-side, #8b5cf626, #8b5cf600);
}
@keyframes site-drift {
    to {
        transform: translate(70px, 50px) scale(1.15);
    }
}
@media (prefers-reduced-motion: reduce) {
    .site .band::before,
    .site .band::after {
        animation: none !important;
    }
}
</style>
