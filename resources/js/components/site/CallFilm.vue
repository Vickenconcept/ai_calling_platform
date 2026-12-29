<script setup lang="ts">
import { Pause, Play } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { customers, faces } from '@/lib/faces';

/**
 * What the product does, told once without a word of explanation: a list of people, all of them called, one of the
 * conversations up close, and everyone sorted by how it went. Every square is one person from start to end.
 */
const PEOPLE = 120;
const chapters = [
    { at: 0, end: 4, name: 'Your list' },
    { at: 4, end: 9, name: 'Everyone is called' },
    { at: 9, end: 20, name: 'Each one is a real talk' },
    { at: 20, end: 30, name: 'You see who needs you' },
];
const LOOP = 30;
const groups = [
    { key: 'yes', count: 68, label: 'Coming' },
    { key: 'moved', count: 21, label: 'Moved' },
    { key: 'later', count: 18, label: 'No answer, tried again later' },
    { key: 'you', count: 8, label: 'Need you' },
    { key: 'stop', count: 5, label: 'Do not call again' },
];
const talk = [
    {
        at: 9.8,
        who: 'agent',
        text: 'Good morning Tunde, this is Ada from Bright Smile Dental. Your check-up is tomorrow at 10. Can you make it?',
    },
    {
        at: 13,
        who: 'person',
        text: 'Not at 10. Could I come at 11? And do you take my insurance?',
    },
    {
        at: 16,
        who: 'agent',
        text: '11 is fine. I will ask the team to call you about the insurance.',
    },
] as const;

// Mixed the same way on the server and in the browser.
const order = Array.from({ length: PEOPLE }, (_, i) => i).sort(
    (a, b) => ((a * 73 + 19) % 127) - ((b * 73 + 19) % 127),
);
const first = 'ABCDEFGIJKLMNOPRSTUWYZ';
const last = 'OABEIKMNUTSDFGLHY';
const people = Array.from({ length: PEOPLE }, (_, i) => {
    const place = order.indexOf(i);
    let group = 0;
    let slot = place;

    while (slot >= groups[group].count) {
        slot -= groups[group].count;
        group++;
    }

    return {
        initials: first[(i * 7) % first.length] + last[(i * 5) % last.length],
        group,
        slot,
        // Called a few at a time, spread over the middle of the film.
        rings: 4.2 + (((i * 37) % PEOPLE) / PEOPLE) * 13.5,
    };
});
// The person we listen to.
const TUNDE = 56;
people[TUNDE].initials = 'TO';
const NEEDS_YOU = 3;
const other = people.find((p) => p.group === NEEDS_YOU && p.slot === 0)!;
[other.group, other.slot, people[TUNDE].group, people[TUNDE].slot] = [
    people[TUNDE].group,
    people[TUNDE].slot,
    other.group,
    other.slot,
];
people[TUNDE].rings = 8.6;

const t = ref(0);
const paused = ref(false);
const still = ref(false);
const field = ref<HTMLElement | null>(null);
const width = ref(1200);
const height = ref(400);
let timer: ReturnType<typeof setInterval> | undefined;
let seen: IntersectionObserver | undefined;
let sized: ResizeObserver | undefined;
const visible = ref(true);

onMounted(() => {
    still.value = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    if (still.value) {
        paused.value = true;
        t.value = 28;
    }

    sized = new ResizeObserver(([entry]) => {
        width.value = entry.contentRect.width;
        height.value = entry.contentRect.height;
    });
    seen = new IntersectionObserver(
        ([entry]) => (visible.value = entry.isIntersecting),
    );

    if (field.value) {
        sized.observe(field.value);
        seen.observe(field.value);
    }

    timer = setInterval(() => {
        if (!paused.value && visible.value && !document.hidden) {
            t.value = (t.value + 0.1) % LOOP;
        }
    }, 100);
});
onBeforeUnmount(() => {
    clearInterval(timer);
    seen?.disconnect();
    sized?.disconnect();
});

const chapter = computed(
    () => chapters.findIndex((c) => t.value >= c.at && t.value < c.end) ?? 0,
);
const jump = (i: number) =>
    (t.value = still.value ? chapters[i].end - 1.5 : chapters[i].at + 0.05);
const talking = computed(() => t.value >= 9 && t.value < 20);
const sorted = computed(() => t.value >= 20);
const narrow = computed(() => width.value < 760);

/** Where everybody stands: in the list, then in the block for how their call went. */
const inList = computed(() => {
    const columns = narrow.value ? 12 : 24;
    const rows = PEOPLE / columns;
    const cell = Math.min(width.value / columns, height.value / rows);
    const left = (width.value - cell * columns) / 2;
    const top = (height.value - cell * rows) / 2;

    return {
        cell,
        spots: people.map((_, i) => [
            left + (i % columns) * cell,
            top + Math.floor(i / columns) * cell,
        ]),
    };
});
const byResult = computed(() => {
    const starts: { x: number; y: number; w: number }[] = [];
    let cell: number;
    let columns: number[];

    if (narrow.value) {
        cell = Math.min(width.value / 17, 24);
        columns = groups.map(() => 17);
        let y = 0;
        groups.forEach((g) => {
            starts.push({ x: 0, y: y + 27, w: width.value });
            y += 27 + Math.ceil(g.count / 17) * cell + 9;
        });
    } else {
        const rows = 6;
        columns = groups.map((g) => Math.max(1, Math.ceil(g.count / rows)));
        const gap = 1.6;
        const total =
            columns.reduce((a, b) => a + Math.max(b, 2.6), 0) +
            gap * (groups.length - 1);
        cell = Math.min(width.value / total, (height.value - 96) / rows);
        let x = 0;
        columns.forEach((c) => {
            starts.push({ x, y: 96, w: Math.max(c, 2.6) * cell });
            x += (Math.max(c, 2.6) + gap) * cell;
        });
    }

    return {
        cell,
        starts,
        spots: people.map((p) => [
            starts[p.group].x + (p.slot % columns[p.group]) * cell,
            starts[p.group].y + Math.floor(p.slot / columns[p.group]) * cell,
        ]),
    };
});
const styles = computed(() => {
    const plan = sorted.value ? byResult.value : inList.value;

    return people.map((p, i) => ({
        width: `${plan.cell * 0.84}px`,
        height: `${plan.cell * 0.84}px`,
        fontSize: `${plan.cell * 0.29}px`,
        borderRadius: `${plan.cell * 0.2}px`,
        transform: `translate(${plan.spots[i][0]}px, ${plan.spots[i][1]}px)`,
        transitionDelay: sorted.value
            ? `${p.group * 110 + p.slot * 7}ms`
            : `${(i % 24) * 12}ms`,
    }));
});
const state = (i: number) => {
    const p = people[i];
    const over = i === TUNDE ? 19.6 : p.rings + 1.7;

    if (t.value < p.rings) {
        return 'idle';
    }

    return t.value < over ? 'ringing' : groups[p.group].key;
};
const called = computed(
    () =>
        people.filter((_, i) => !['idle', 'ringing'].includes(state(i))).length,
);
const line = computed(() => talk.filter((l) => t.value >= l.at).at(-1));
const noted = computed(() => t.value >= 18);
const caption = computed(
    () =>
        [
            '120 patients have a visit tomorrow. Someone has to ring them all.',
            'Your agent starts at nine, several calls at a time.',
            'Nobody hears a recording. It listens, answers and changes the plan.',
            'Eight people need you. Everyone else is taken care of.',
        ][chapter.value],
);
const BARS = 40;
const wave = computed(() =>
    Array.from({ length: BARS }, (_, i) => {
        const loud = line.value && t.value - line.value.at < 2.7 ? 1 : 0.05;

        return Math.max(
            0.06,
            loud *
                Math.abs(Math.sin(i * 0.9 + t.value * 7)) *
                Math.abs(Math.sin(i * 0.33 - t.value * 3)) *
                Math.sin((Math.PI * (i + 1)) / (BARS + 1)) *
                1.3,
        );
    }),
);
</script>

<template>
    <figure class="film" :class="{ talking, sorted }">
        <figcaption class="top-line">
            <span class="caption">{{ caption }}</span>
            <span class="count" aria-hidden="true"
                ><b>{{ called }}</b> of {{ PEOPLE }} called</span
            >
        </figcaption>

        <div ref="field" class="field" aria-hidden="true">
            <i
                v-for="(p, i) in people"
                :key="i"
                class="person"
                :class="[state(i), { him: i === TUNDE }]"
                :style="styles[i]"
            >
                <img
                    v-if="p.group === NEEDS_YOU"
                    :src="
                        i === TUNDE
                            ? customers[0]
                            : (customers[p.slot] ?? customers[1])
                    "
                    alt=""
                />
                <template v-else>{{ narrow ? '' : p.initials }}</template></i
            >

            <div
                v-for="(g, n) in groups"
                :key="g.key"
                class="label"
                :class="g.key"
                :style="{
                    transform: `translate(${byResult.starts[n].x}px, ${byResult.starts[n].y - (narrow ? 25 : 92)}px)`,
                    width: `${byResult.starts[n].w + (narrow ? 0 : 22)}px`,
                }"
            >
                <b>{{ g.count }}</b><span>{{ g.label }}</span>
            </div>

            <Transition name="near">
                <div v-if="talking" class="call">
                    <div class="who">
                        <img
                            :src="faces.ada"
                            alt=""
                            :class="{ loud: line?.who === 'agent' }"
                        />
                        <p><b>Ada</b>AI agent</p>
                        <span class="wave" :class="line?.who"
                            ><i
                                v-for="(h, i) in wave"
                                :key="i"
                                :style="{ transform: `scaleY(${h})` }"
                        /></span>
                        <p class="right"><b>Tunde O.</b>+234 803 •••</p>
                        <img
                            :src="faces.tunde"
                            alt=""
                            :class="{ loud: line?.who === 'person' }"
                        />
                    </div>
                    <Transition name="line" mode="out-in">
                        <p
                            v-if="line"
                            :key="line.at"
                            class="words"
                            :class="line.who"
                        >
                            {{ line.text }}
                        </p>
                        <p v-else class="words quiet">Ringing…</p>
                    </Transition>
                    <div class="result" :class="{ on: noted }">
                        <p><span>Visit</span>Moved to 11:00</p>
                        <p class="ask">
                            <span>For you</span>Is his insurance accepted?
                        </p>
                    </div>
                </div>
            </Transition>
        </div>

        <div class="chapters">
            <button
                type="button"
                class="toggle"
                :aria-label="paused ? 'Play' : 'Pause'"
                @click="paused = !paused"
            >
                <Play v-if="paused" class="size-4 fill-current" /><Pause
                    v-else
                    class="size-4 fill-current"
                />
            </button>
            <button
                v-for="(c, i) in chapters"
                :key="c.name"
                type="button"
                class="chapter"
                :aria-current="chapter === i ? 'step' : undefined"
                @click="jump(i)"
            >
                <span class="rail"
                    ><s
                        :style="{
                            transform: `scaleX(${Math.min(1, Math.max(0, (t - c.at) / (c.end - c.at)))})`,
                        }" /></span
                ><span class="name">{{ c.name }}</span>
            </button>
        </div>
    </figure>
</template>

<style scoped>
.film {
    --yes: #5b8cff;
    --moved: #39c7b3;
    --later: #5d6a8c;
    --you: #ffc145;
    --stop: #f0716b;
    color: #fff;
}
b {
    font-weight: 500;
}
.top-line {
    display: flex;
    min-height: 3em;
    align-items: baseline;
    justify-content: space-between;
    gap: 24px;
    padding-bottom: 18px;
    font-size: 18px;
}
.caption {
    max-width: 60ch;
    color: #d3dcf2;
}
.count {
    flex: none;
    color: #9aa8cc;
    font-variant-numeric: tabular-nums;
}
.count b {
    color: #fff;
}
.field {
    position: relative;
    height: clamp(260px, 25vw, 380px);
}
.person {
    position: absolute;
    display: grid;
    place-items: center;
    background: #1c2a56;
    color: #8d9dca;
    font-style: normal;
    font-weight: 500;
    letter-spacing: -0.02em;
    transition:
        transform 1s cubic-bezier(0.65, 0, 0.2, 1),
        width 1s cubic-bezier(0.65, 0, 0.2, 1),
        height 1s cubic-bezier(0.65, 0, 0.2, 1),
        opacity 0.5s,
        background-color 0.35s,
        color 0.35s;
}
.ringing {
    background: #fff;
    color: #101a3c;
    animation: ring 0.75s ease-in-out infinite alternate;
}
@keyframes ring {
    to {
        box-shadow: 0 0 0 5px #ffffff30;
    }
}
.yes {
    background: var(--yes);
    color: #0b1a45;
}
.moved {
    background: var(--moved);
    color: #06302b;
}
.later {
    background: #3a4670;
    color: #a3afd2;
}
.you {
    background: var(--you);
    color: #3f2a00;
}
.stop {
    background: var(--stop);
    color: #41100e;
}
.talking .person {
    opacity: 0.2;
}
.label {
    position: absolute;
    display: grid;
    background: none;
    color: #fff;
    opacity: 0;
    transition: opacity 0.3s;
}
.label b {
    font-size: 40px;
    letter-spacing: -0.04em;
    line-height: 1;
}
.label span {
    margin-top: 5px;
    color: #a9b6d8;
    font-size: 14.5px;
    line-height: 1.25;
}
.label.you b,
.label.you span {
    color: var(--you);
}
.sorted .label {
    opacity: 1;
    transition: opacity 0.6s 0.9s;
}

/* One call, up close, while the rest go on behind it. */
.call {
    position: absolute;
    top: 50%;
    left: 50%;
    display: grid;
    width: min(860px, 100%);
    gap: 22px;
    padding: 28px 32px 30px;
    border-radius: 20px;
    background: #fff;
    box-shadow: 0 40px 100px -30px #000c;
    color: #10183a;
    transform: translate(-50%, -50%);
}
.who {
    display: flex;
    align-items: center;
    gap: 12px;
    color: #5c678a;
    font-size: 16px;
}
.who b {
    color: #10183a;
}
.who p b {
    display: block;
    font-size: 18px;
}
.who .right {
    text-align: right;
}
.who img {
    width: 84px;
    height: 84px;
    flex: none;
    border-radius: 20px;
    outline: 3px solid transparent;
    outline-offset: 3px;
    transition: outline-color 0.3s;
}
.who img.loud {
    outline-color: #2f5bea;
}
.who .right + img.loud {
    outline-color: #ffb52e;
}
.person img {
    width: 100%;
    height: 100%;
    border-radius: inherit;
    object-fit: cover;
}
.person.you {
    padding: 3px;
}
.wave {
    display: flex;
    height: 34px;
    flex: 1;
    align-items: center;
    justify-content: center;
    gap: 3px;
}
.wave i {
    width: 3px;
    height: 100%;
    border-radius: 3px;
    background: #2f5bea;
    transition: transform 0.12s linear;
}
.wave.person-line i,
.wave.person i {
    background: #e79a1c;
}
.wave.person {
    position: static;
    display: flex;
    background: none;
    transition: none;
    opacity: 1;
}
.words {
    min-height: 2.6em;
    font-size: clamp(20px, 2.1vw, 29px);
    font-weight: 500;
    letter-spacing: -0.025em;
    line-height: 1.28;
    text-wrap: pretty;
}
.words.person {
    position: static;
    display: block;
    background: none;
    color: #a86a06;
    letter-spacing: -0.025em;
    opacity: 1;
}
.words.quiet {
    color: #8c96b4;
}
.result {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
}
.result p {
    padding: 9px 16px 10px;
    border-radius: 11px;
    background: #dcf5f0;
    font-size: 16px;
    font-weight: 500;
    opacity: 0;
    transform: translateY(8px);
    transition:
        opacity 0.4s,
        transform 0.4s;
}
.result .ask {
    background: #fff0cf;
    transition-delay: 0.35s;
}
.result.on p {
    opacity: 1;
    transform: none;
}
.result span {
    margin-right: 9px;
    font-weight: 400;
    opacity: 0.65;
}
.near-enter-active,
.near-leave-active {
    transition:
        opacity 0.4s,
        transform 0.55s cubic-bezier(0.2, 0.8, 0.2, 1);
}
.near-enter-from,
.near-leave-to {
    opacity: 0;
    transform: translate(-50%, -50%) scale(0.35);
}
.line-enter-active,
.line-leave-active {
    transition: opacity 0.22s;
}
.line-enter-from,
.line-leave-to {
    opacity: 0;
}

.chapters {
    display: grid;
    grid-template-columns: auto repeat(4, 1fr);
    align-items: center;
    gap: 18px;
    margin-top: 34px;
}
.toggle {
    display: grid;
    width: 42px;
    height: 42px;
    place-items: center;
    border-radius: 50%;
    background: #ffffff1a;
}
.toggle:hover {
    background: #ffffff33;
}
.chapter {
    display: grid;
    min-height: 44px;
    align-content: center;
    gap: 10px;
    color: #93a1c6;
    font-size: 15px;
    text-align: left;
    transition: color 0.2s;
}
.chapter:hover,
.chapter[aria-current] {
    color: #fff;
}
.rail {
    height: 3px;
    overflow: hidden;
    border-radius: 3px;
    background: #ffffff26;
}
.rail s {
    display: block;
    height: 100%;
    background: #fff;
    transform-origin: left;
}
button:focus-visible {
    border-radius: 8px;
    outline: 2px solid #9db8ff;
    outline-offset: 4px;
}
@media (max-width: 820px) {
    .top-line {
        display: grid;
        min-height: 5.4em;
        align-content: start;
        gap: 4px;
        font-size: 17px;
    }
    .field {
        height: 440px;
    }
    .label {
        display: flex;
        align-items: baseline;
        gap: 8px;
    }
    .label b {
        font-size: 18px;
    }
    .label span {
        margin: 0;
    }
    .call {
        gap: 16px;
        padding: 20px;
    }
    .wave {
        display: none !important;
    }
    .who {
        justify-content: space-between;
    }
    .who .right {
        margin-left: auto;
    }
    .who img {
        width: 60px;
        height: 60px;
    }
    .words {
        min-height: 7.8em;
    }
    .chapters {
        gap: 9px;
        margin-top: 24px;
    }
    .chapter .name {
        display: none;
    }
}
@media (prefers-reduced-motion: reduce) {
    .film * {
        transition: none !important;
        animation: none !important;
    }
}
</style>
