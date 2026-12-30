<script setup lang="ts">
import { Clock3, ShieldCheck, Users, Wallet } from '@lucide/vue';
import { ref } from 'vue';
import { customers } from '@/lib/faces';

/** A panel to try: switch every call off and watch them stop. */
const on = ref(true);
const callers = customers.slice(0, 6);
const rules = [
    {
        icon: Clock3,
        title: 'Only at decent hours',
        text: 'In their time zone, on the days you choose.',
    },
    {
        icon: ShieldCheck,
        title: 'No means no',
        text: 'Anyone who asks you to stop is never called again.',
    },
    {
        icon: Wallet,
        title: 'No surprise bills',
        text: 'You add credit first. When it runs out, calls wait.',
    },
    {
        icon: Users,
        title: 'Your team, with roles',
        text: 'Owners and admins hold the numbers and settings.',
    },
];
</script>

<template>
    <div class="board" :class="{ off: !on }">
        <div class="card main">
            <div class="crowd" aria-hidden="true">
                <span v-for="(f, i) in callers" :key="f" :style="{ '--n': i }"
                    ><img :src="f" alt=""
                /></span>
            </div>
            <div class="switch">
                <p>
                    <b>{{ on ? '6 calls live' : 'Every call is stopped' }}</b>{{
                        on ? 'Try the switch' : 'Nobody else is rung'
                    }}
                </p>
                <button
                    type="button"
                    role="switch"
                    :aria-checked="on"
                    aria-label="Calls"
                    @click="on = !on"
                >
                    <i />
                </button>
            </div>
        </div>
        <ul class="rules">
            <li v-for="rule in rules" :key="rule.title">
                <component :is="rule.icon" class="size-5" />
                <div>
                    <h3>{{ rule.title }}</h3>
                    <p>{{ rule.text }}</p>
                </div>
            </li>
        </ul>
    </div>
</template>

<style scoped>
.board {
    display: grid;
    max-width: 960px;
    grid-template-columns: 1fr 1fr;
    gap: 56px;
    align-items: center;
    margin-inline: auto;
    color: #fff;
}
b,
h3 {
    font-weight: 600;
}
.rules li {
    display: flex;
    gap: 18px;
    padding-block: 22px;
}
.rules li + li {
    border-top: 1px solid #ffffff17;
}
.rules svg {
    flex: none;
    margin-top: 3px;
    color: #7ea2ff;
}
h3 {
    font-family: 'Bricolage Grotesque', 'Onest', sans-serif;
    font-size: 19px;
    letter-spacing: -0.02em;
}
.rules p {
    color: #b8c4e4;
    font-size: 16px;
    line-height: 1.5;
}
.main {
    justify-content: space-between;
    display: flex;
    flex-direction: column;
    gap: 20px;
    min-height: 400px;
    padding: 26px;
    border-radius: 24px;
    background: #2547d9;
    transition: background-color 0.4s;
}
.off .main {
    background: #3a4365;
}
.crowd {
    display: grid;
    flex: 1;
    grid-template-columns: repeat(3, 1fr);
    align-content: center;
    gap: 26px;
    padding: 12px 8px;
}
.crowd span {
    position: relative;
    justify-self: center;
    width: min(92px, 100%);
    aspect-ratio: 1;
}
.crowd span::before {
    position: absolute;
    inset: 0;
    border: 2px solid #fff;
    border-radius: 50%;
    animation: out 1.8s calc(var(--n) * -0.37s) ease-out infinite;
    content: '';
}
@keyframes out {
    to {
        opacity: 0;
        transform: scale(1.42);
    }
}
.off .crowd span::before {
    display: none;
}
.crowd img {
    position: relative;
    width: 100%;
    border-radius: 50%;
    transition: filter 0.4s;
}
.off .crowd img {
    filter: grayscale(1) brightness(0.65);
}
.switch {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    padding: 18px 20px;
    border-radius: 18px;
    background: #fff;
    color: #5a6480;
    font-size: 16px;
}
.switch b {
    display: block;
    color: #0f1838;
    font-size: 19px;
}
.switch button {
    width: 78px;
    height: 44px;
    flex: none;
    padding: 5px;
    border-radius: 44px;
    background: #17a884;
    transition: background-color 0.3s;
}
.off .switch button {
    background: #e5484d;
}
.switch i {
    display: block;
    width: 34px;
    height: 34px;
    border-radius: 50%;
    background: #fff;
    transform: translateX(34px);
    transition: transform 0.3s cubic-bezier(0.2, 0.9, 0.2, 1.2);
}
.off .switch i {
    transform: none;
}
.switch button:focus-visible {
    outline: 3px solid #0f1838;
    outline-offset: 3px;
}
@media (max-width: 820px) {
    .board {
        grid-template-columns: minmax(0, 1fr);
        gap: 28px;
    }
}
</style>
