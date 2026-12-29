<script setup lang="ts">
import {
    Check,
    Church,
    Cross,
    GraduationCap,
    Mic,
    NotebookPen,
    PhoneCall,
    PhoneOff,
    Store,
    Volume2,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { useScene } from '@/composables/useScene';
import { faces } from '@/lib/faces';

/**
 * Four businesses, each with a call you can watch the way it looks in the workspace: who is on the line, the
 * conversation as it happens, and the record filling in beside it.
 */
const calls = [
    {
        key: 'Clinic',
        icon: Cross,
        business: 'Grace Clinic',
        purpose: 'Appointment reminder',
        agent: 'Ada',
        face: faces.ada,
        person: 'Mrs Bello',
        phone: '0802 ••• 0144',
        other: faces.grace,
        talk: [
            [
                'a',
                'Hello Mrs Bello, this is Ada, an AI assistant at Grace Clinic. Can you make it tomorrow at 9?',
            ],
            ['p', 'Oh, I will be travelling tomorrow. Is Monday free?'],
            ['a', 'Monday has 9 or 11 in the morning. Which suits you?'],
            ['p', '9 is better. Do I need to bring anything?'],
            ['a', 'Just your clinic card. Monday at 9 is yours. Safe journey!'],
        ],
        notes: [
            ['Reached', 'Yes, on the first try', 1],
            ['Answer', 'Cannot make tomorrow', 2],
            ['New time', 'Monday, 09:00', 4],
            ['Asked about', 'What to bring', 4],
        ],
        outcome: 'Visit moved',
        after: ['Appointments updated', 'Summary saved to the contact'],
    },
    {
        key: 'School',
        icon: GraduationCap,
        business: 'Hillcrest School',
        purpose: 'Admission follow-up',
        agent: 'Emeka',
        face: faces.emeka,
        person: 'Mei L.',
        phone: '0809 ••• 0163',
        other: faces.mei,
        talk: [
            [
                'a',
                'Hi Mei, Emeka here, the AI assistant at Hillcrest School. You asked about a place in Year 4.',
            ],
            ['p', 'Yes! Is there still space this term?'],
            [
                'a',
                'There is. Would you like to see the school first? Friday at 2 is open.',
            ],
            ['p', 'Friday works. My husband will come too.'],
            ['a', 'Lovely. I have put down two of you for Friday at 2.'],
        ],
        notes: [
            ['Reached', 'Yes', 1],
            ['Interest', 'Year 4, this term', 2],
            ['Visit', 'Friday, 14:00', 4],
            ['Coming', 'Two parents', 4],
        ],
        outcome: 'School visit booked',
        after: ['Added to Appointments', 'Marked as a warm lead'],
    },
    {
        key: 'Shop',
        icon: Store,
        business: 'Lekki Furniture',
        purpose: 'Order ready',
        agent: 'Zainab',
        face: faces.zainab,
        person: 'David R.',
        phone: '0805 ••• 0187',
        other: faces.david,
        talk: [
            [
                'a',
                'Hi David, I am Zainab, an AI assistant at Lekki Furniture. Your dining table is ready.',
            ],
            ['p', 'Great. Can you bring it on Saturday?'],
            [
                'a',
                'I will pass that to the delivery team. Morning or afternoon?',
            ],
            ['p', 'Morning. And the address has changed.'],
            [
                'a',
                'Noted. Someone from the team will ring you to take the new one.',
            ],
        ],
        notes: [
            ['Reached', 'Yes', 1],
            ['Wants', 'Saturday delivery', 2],
            ['Best time', 'Morning', 4],
            ['Heads up', 'Address has changed', 4],
        ],
        outcome: 'Needs your team',
        after: ['Team alerted by email', 'Follow-up added'],
    },
    {
        key: 'Church',
        icon: Church,
        business: 'Living Word',
        purpose: 'We missed you',
        agent: 'Funmi',
        face: faces.funmi,
        person: 'Brother Sam',
        phone: '0803 ••• 0121',
        other: faces.bello,
        talk: [
            [
                'a',
                'Good evening Brother Sam, this is Funmi, the AI assistant at Living Word. We missed you on Sunday.',
            ],
            ['p', 'Thank you. My mother is in hospital.'],
            ['a', 'I am so sorry. Would you like Pastor to call you?'],
            ['p', 'Yes, please. After work is best.'],
            ['a', 'I will ask him to ring after 6. We are praying with you.'],
        ],
        notes: [
            ['Reached', 'Yes', 1],
            ['Situation', 'Mother in hospital', 2],
            ['Wants', 'A call from Pastor', 4],
            ['Best time', 'After 18:00', 4],
        ],
        outcome: 'Pastor to call',
        after: ['Team alerted by email', 'Follow-up added'],
    },
];

const LINE = 2.3;
const END = 12.4;
const root = ref<HTMLElement | null>(null);
const { t, restart } = useScene(root, 17, 15);
const at = ref(0);
const call = computed(() => calls[at.value]);
const pick = (i: number) => {
    at.value = i;
    restart();
};
const said = computed(() =>
    call.value.talk
        .map(([who, words], i) => ({ who, words, at: 0.6 + i * LINE }))
        .filter((line) => t.value >= line.at),
);
const finished = computed(() => t.value >= END);
const talking = computed(() =>
    finished.value ? null : (said.value.at(-1)?.who ?? null),
);
const known = (line: number) => said.value.length > line;
const stamp = (seconds: number) =>
    `0:${String(Math.round(seconds * 4.4)).padStart(2, '0')}`;
const clock = computed(() => stamp(Math.min(t.value, END)));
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
                <component :is="c.icon" class="size-4.5" />{{ c.key }}
            </button>
        </div>

        <div class="window">
            <header>
                <span class="dots" aria-hidden="true"><i /><i /><i /></span>
                <p>
                    <b>{{ call.business }}</b>{{ call.purpose }}
                </p>
                <span class="state" :class="{ ended: finished }"
                    ><i />{{ finished ? 'Call ended' : 'On the call' }}
                    <em>{{ clock }}</em></span
                >
            </header>

            <div class="body">
                <section class="line">
                    <div class="person" :class="{ on: talking === 'a' }">
                        <img :src="call.face" alt="" />
                        <p>
                            <b>{{ call.agent }}</b>AI agent
                        </p>
                        <span class="wave" aria-hidden="true"
                            ><i v-for="n in 7" :key="n" :style="{ '--n': n }"
                        /></span>
                    </div>
                    <span class="joint" aria-hidden="true"
                        ><PhoneCall class="size-4"
                    /></span>
                    <div class="person guest" :class="{ on: talking === 'p' }">
                        <img :src="call.other" alt="" />
                        <p>
                            <b>{{ call.person }}</b>{{ call.phone }}
                        </p>
                        <span class="wave" aria-hidden="true"
                            ><i v-for="n in 7" :key="n" :style="{ '--n': n }"
                        /></span>
                    </div>
                    <p class="keys" aria-hidden="true">
                        <span><Mic class="size-4.5" /></span>
                        <span><Volume2 class="size-4.5" /></span>
                        <span class="end"><PhoneOff class="size-4.5" /></span>
                    </p>
                </section>

                <section class="talk">
                    <h4>Conversation</h4>
                    <TransitionGroup tag="ol" name="bubble">
                        <li
                            v-for="line in said"
                            :key="call.key + line.at"
                            :class="line.who"
                        >
                            <small
                                >{{
                                    line.who === 'a' ? call.agent : call.person
                                }}
                                · {{ stamp(line.at) }}</small
                            >
                            <p>{{ line.words }}</p>
                        </li>
                    </TransitionGroup>
                </section>

                <section class="record">
                    <h4><NotebookPen class="size-4" />Written down for you</h4>
                    <dl>
                        <div
                            v-for="[label, value, line] in call.notes"
                            :key="label"
                        >
                            <dt>{{ label }}</dt>
                            <dd v-if="known(line as number)">{{ value }}</dd>
                            <dd v-else class="blank" />
                        </div>
                    </dl>
                    <div class="result" :class="{ in: finished }">
                        <p class="outcome">{{ call.outcome }}</p>
                        <ul>
                            <li v-for="step in call.after" :key="step">
                                <Check class="size-3.5" />{{ step }}
                            </li>
                        </ul>
                    </div>
                </section>
            </div>
        </div>
    </div>
</template>

<style scoped>
b {
    font-weight: 600;
}
.picks {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 8px;
    margin-bottom: 22px;
}
.picks button {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    padding: 10px 20px 10px 16px;
    border-radius: 40px;
    background: #fff;
    color: #48526f;
    font-weight: 500;
    box-shadow: 0 10px 24px -18px #0b1535aa;
    transition:
        background-color 0.25s,
        color 0.25s;
}
.picks button:hover {
    color: #2547d9;
}
.picks button[aria-pressed='true'] {
    background: #2547d9;
    color: #fff;
}
button:focus-visible {
    outline: 2px solid #2547d9;
    outline-offset: 3px;
}

.window {
    overflow: hidden;
    border-radius: 26px;
    background: #fff;
    color: #0f1838;
    box-shadow: 0 60px 110px -60px #0b1535cc;
    text-align: left;
}
header {
    display: flex;
    align-items: center;
    gap: 18px;
    padding: 14px 20px;
    background: #0b1535;
    color: #fff;
}
.dots {
    display: flex;
    gap: 6px;
}
.dots i {
    width: 10px;
    height: 10px;
    border-radius: 50%;
    background: #ffffff33;
}
header p {
    display: flex;
    flex-wrap: wrap;
    gap: 0 10px;
    color: #a9b7e2;
    font-size: 14.5px;
}
header p b {
    color: #fff;
}
.state {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-left: auto;
    padding: 5px 13px;
    border-radius: 30px;
    background: #17a88433;
    color: #7ff0cb;
    font-size: 13.5px;
    font-weight: 500;
    white-space: nowrap;
}
.state i {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: currentColor;
    animation: blink 1.2s ease-in-out infinite alternate;
}
@keyframes blink {
    to {
        opacity: 0.25;
    }
}
.state em {
    color: #fff;
    font-style: normal;
    font-variant-numeric: tabular-nums;
}
.state.ended {
    background: #ffffff1a;
    color: #b8c4e4;
}
.state.ended i {
    animation: none;
}

.body {
    display: grid;
    height: 540px;
    grid-template-columns: 250px minmax(0, 1fr) 290px;
}
.line {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 10px;
    padding: 20px;
    background: linear-gradient(#152354, #0b1535);
    color: #fff;
}
.person {
    display: grid;
    width: 100%;
    justify-items: center;
    gap: 8px;
    padding: 14px 10px 10px;
    border: 2px solid transparent;
    border-radius: 20px;
    background: #ffffff0d;
    text-align: center;
    transition:
        border-color 0.3s,
        background-color 0.3s;
}
.person.on {
    border-color: #5b8cff;
    background: #2f5bea33;
}
.guest.on {
    border-color: #ffc145;
    background: #ffc14522;
}
.person img {
    width: 88px;
    height: 88px;
    border-radius: 50%;
    object-fit: cover;
    object-position: 50% 12%;
}
.person p {
    display: grid;
    color: #a9b7e2;
    font-size: 13px;
    line-height: 1.35;
}
.person b {
    color: #fff;
    font-size: 16.5px;
}
.wave {
    display: flex;
    height: 20px;
    align-items: center;
    gap: 3px;
}
.wave i {
    width: 3px;
    height: 4px;
    border-radius: 3px;
    background: #ffffff55;
}
.on .wave i {
    background: #fff;
    animation: talk 0.6s calc(var(--n) * -0.11s) ease-in-out infinite alternate;
}
@keyframes talk {
    to {
        height: 20px;
    }
}
.joint {
    display: grid;
    width: 34px;
    height: 34px;
    flex: none;
    place-items: center;
    border-radius: 50%;
    background: #17a884;
}
.keys {
    display: flex;
    gap: 10px;
    margin-top: 6px;
}
.keys span {
    display: grid;
    width: 42px;
    height: 42px;
    place-items: center;
    border-radius: 50%;
    background: #ffffff1f;
}
.keys .end {
    background: #e5484d;
}

h4 {
    display: flex;
    align-items: center;
    gap: 8px;
    color: #6a7490;
    font-size: 13.5px;
    font-weight: 600;
}
.talk {
    display: flex;
    min-height: 0;
    flex-direction: column;
    padding: 16px 20px;
    background: #f4f6fd;
}
.talk ol {
    display: flex;
    min-height: 0;
    flex: 1;
    flex-direction: column;
    justify-content: flex-end;
    gap: 9px;
    overflow: hidden;
}
.talk li {
    display: grid;
    flex: none;
    justify-items: start;
    gap: 3px;
}
.talk li.p {
    justify-items: end;
}
.talk small {
    color: #8a93ad;
    font-size: 11.5px;
    font-variant-numeric: tabular-nums;
}
.talk li p {
    max-width: 84%;
    padding: 9px 14px 10px;
    border-radius: 5px 16px 16px;
    background: #fff;
    box-shadow: 0 8px 18px -14px #0b1535aa;
    font-size: 14.5px;
    line-height: 1.4;
}
.talk li.p p {
    border-radius: 16px 5px 16px 16px;
    background: #2547d9;
    color: #fff;
}
.bubble-enter-active {
    transition:
        opacity 0.35s,
        transform 0.4s cubic-bezier(0.2, 0.9, 0.2, 1.15);
}
.bubble-enter-from {
    opacity: 0;
    transform: translateY(14px) scale(0.94);
}

.record {
    display: flex;
    flex-direction: column;
    gap: 12px;
    padding: 16px 18px;
    border-left: 1px solid #e6eaf5;
}
dl div {
    padding-block: 9px;
    border-bottom: 1px solid #eef1f8;
}
dt {
    color: #8a93ad;
    font-size: 12px;
}
dd {
    min-height: 22px;
    font-size: 15px;
    font-weight: 500;
    animation: fill 0.5s ease both;
}
@keyframes fill {
    from {
        background: #dfe6ff;
        opacity: 0.3;
    }
}
dd.blank::before {
    display: block;
    width: 62%;
    height: 9px;
    margin-top: 6px;
    border-radius: 9px;
    background: #e8ecf6;
    content: '';
    animation: none;
}
.result {
    margin-top: auto;
    padding: 13px 14px;
    border-radius: 16px;
    background: #e2f7ef;
    opacity: 0;
    transform: translateY(14px);
    transition: 0.45s cubic-bezier(0.2, 0.9, 0.2, 1.15);
}
.result.in {
    opacity: 1;
    transform: none;
}
.outcome {
    color: #0b6b52;
    font-size: 17px;
    font-weight: 600;
}
.result li {
    display: flex;
    align-items: center;
    gap: 7px;
    margin-top: 5px;
    color: #2c5b4f;
    font-size: 13px;
}

@media (max-width: 1100px) {
    .body {
        grid-template-columns: 210px minmax(0, 1fr);
        grid-template-rows: 500px auto;
        height: auto;
    }
    .record {
        grid-column: 1 / -1;
        border-top: 1px solid #e6eaf5;
        border-left: 0;
    }
    dl {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 0 18px;
    }
}
@media (max-width: 700px) {
    .picks button {
        padding: 8px 13px 8px 11px;
        font-size: 14.5px;
    }
    header {
        gap: 10px;
        padding: 12px 14px;
    }
    .dots {
        display: none;
    }
    .body {
        grid-template-columns: minmax(0, 1fr);
        grid-template-rows: auto 420px auto;
    }
    .line {
        flex-direction: row;
        align-items: stretch;
        padding: 12px;
    }
    .person {
        padding: 10px 4px 8px;
    }
    .person img {
        width: 60px;
        height: 60px;
    }
    .joint,
    .keys {
        display: none;
    }
    .talk {
        padding: 12px;
    }
}
</style>
