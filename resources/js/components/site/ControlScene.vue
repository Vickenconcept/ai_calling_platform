<script setup lang="ts">
import {
    Ban,
    Check,
    Clock3,
    KeyRound,
    ShieldCheck,
    Users,
    Wallet,
} from '@lucide/vue';
import { ref } from 'vue';
import { customers, faces } from '@/lib/faces';

/** A panel to try: switch every call off and watch them stop. */
const consent = [
    ['Agreed to be called', 'From your import · 12 Mar', 'yes'],
    ['Asked not to be called', 'Said so on a call · 4 Apr', 'no'],
];
const spent = [
    ['Call to Tunde O.', '2 min', '-$0.30'],
    ['Call to Grace B.', '1 min', '-$0.15'],
    ['Credit added', 'Card', '+$10.00'],
];
const on = ref(true);
const team = [
    ['Funmi A.', 'Owner', faces.funmi],
    ['David R.', 'Admin', faces.david],
    ['Mei L.', 'Member', faces.mei],
];
</script>

<template>
    <div class="board" :class="{ off: !on }">
        <div class="card main">
            <div class="crowd" aria-hidden="true">
                <span v-for="(f, i) in customers" :key="f" :style="{ '--n': i }"
                    ><img :src="f" alt=""
                /></span>
            </div>
            <div class="switch">
                <p>
                    <b>{{ on ? '8 calls live' : 'Every call is stopped' }}</b>{{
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
        <div class="card">
            <h3>
                <span><Users class="size-5" /></span>Your team, with roles
            </h3>
            <p v-for="[name, role, face] in team" :key="name" class="mate">
                <img :src="face" alt="" /><b>{{ name }}</b
                ><span>{{ role }}</span>
            </p>
            <p class="small">Numbers and keys are for owners and admins.</p>
        </div>
        <div class="card">
            <h3>
                <span><ShieldCheck class="size-5" /></span>Consent, on record
            </h3>
            <p class="mate">
                <img :src="faces.bello" alt="" class="grey" /><b>Sam B.</b
                ><span class="stop"
                    ><Ban class="size-4" />Never called again</span
                >
            </p>
            <p v-for="[what, where, kind] in consent" :key="what" class="entry">
                <i :class="kind"
                    ><Check v-if="kind === 'yes'" class="size-3.5" /><Ban
                        v-else
                        class="size-3.5"
                /></i>
                <span
                    ><b>{{ what }}</b
                    >{{ where }}</span
                >
            </p>
        </div>
        <div class="card">
            <h3>
                <span><Clock3 class="size-5" /></span>Only at decent hours
            </h3>
            <div class="hours" aria-label="Calls go out from 9 to 5">
                <i /><s /><i />
            </div>
            <p class="scale">
                <span>00</span><span>09:00</span><span>17:00</span
                ><span>24</span>
            </p>
            <p class="small">
                In the time zone of the person called, on the days you choose.
            </p>
        </div>
        <div class="card">
            <h3>
                <span><Wallet class="size-5" /></span>A budget that holds
            </h3>
            <p class="money">$12.50</p>
            <p v-for="[what, how, amount] in spent" :key="what" class="row">
                <span
                    >{{ what }}<small>{{ how }}</small></span
                ><b>{{ amount }}</b>
            </p>
            <p class="small">Runs out? Calls wait. No bill arrives.</p>
        </div>
        <div class="card wide">
            <h3>
                <span><KeyRound class="size-5" /></span>Fits your systems
            </h3>
            <div class="api">
                <pre><code><b>GET</b> /api/v1/workspaces/acme/calls
Authorization: Bearer acp_••••7f2a

{ "outcome": "appointment_booked",
  "duration_seconds": 72,
  "summary": "Moved to Monday, 9:00" }</code></pre>
                <p class="small">
                    Contacts, campaigns and results through an API, with
                    read-only keys when that is all you need.
                </p>
            </div>
        </div>
    </div>
</template>

<style scoped>
.board {
    display: grid;
    grid-template-columns: 1.15fr 1fr 1fr;
    gap: 18px;
}
b,
h3 {
    font-weight: 600;
}
.card {
    display: flex;
    flex-direction: column;
    gap: 14px;
    padding: 26px;
    border-radius: 24px;
    background: #16224d;
    color: #fff;
}
h3 {
    font-family: 'Bricolage Grotesque', 'Onest', sans-serif;
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 4px;
    font-size: 19px;
    letter-spacing: -0.02em;
}
h3 > span {
    display: grid;
    width: 38px;
    height: 38px;
    flex: none;
    place-items: center;
    border-radius: 12px;
    background: #2f5bea;
}
.entry {
    display: flex;
    gap: 11px;
    align-items: flex-start;
    color: #b8c4e4;
    font-size: 14.5px;
    line-height: 1.35;
}
.entry b {
    display: block;
    color: #fff;
    font-weight: 500;
    font-size: 15.5px;
}
.entry i {
    display: grid;
    width: 24px;
    height: 24px;
    flex: none;
    place-items: center;
    border-radius: 8px;
}
.entry i.yes {
    background: #17a884;
}
.entry i.no {
    background: #e5484d;
}
.hours {
    display: flex;
    height: 38px;
    gap: 3px;
    margin-top: 8px;
}
.hours i {
    flex: 9;
    border-radius: 8px;
    background: #ffffff14;
}
.hours i:last-child {
    flex: 7;
}
.hours s {
    flex: 8;
    border-radius: 8px;
    background: #2f5bea;
}
.scale {
    display: flex;
    justify-content: space-between;
    margin-top: -8px;
    color: #b8c4e4;
    font-size: 13px;
    font-variant-numeric: tabular-nums;
}
.row {
    display: flex;
    justify-content: space-between;
    padding-top: 10px;
    border-top: 1px solid #ffffff1c;
    font-size: 15px;
}
.row small {
    display: block;
    color: #9aa8d0;
    font-size: 13px;
}
.row b {
    font-variant-numeric: tabular-nums;
    font-weight: 500;
}
.wide {
    grid-column: 2 / -1;
}
.api {
    display: grid;
    grid-template-columns: 1.2fr 1fr;
    gap: 22px;
    align-items: center;
}
pre {
    overflow-x: auto;
    padding: 16px 18px;
    border-radius: 14px;
    background: #0b1535;
    color: #cdd7f5;
    font-size: 13.5px;
    line-height: 1.7;
}
pre b {
    color: #6fe0b8;
}
.main {
    justify-content: space-between;
    grid-row: span 3;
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
    gap: 22px;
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
.mate {
    display: flex;
    align-items: center;
    gap: 13px;
    font-size: 16px;
}
.mate b {
    font-weight: 500;
}
.mate img {
    width: 42px;
    height: 42px;
    border-radius: 13px;
}
.mate span {
    display: flex;
    align-items: center;
    gap: 6px;
    margin-left: auto;
    padding: 5px 12px;
    border-radius: 9px;
    background: #ffffff1c;
    font-size: 14.5px;
}
.mate .stop {
    background: #f0716b;
    color: #3d0e0c;
    font-weight: 500;
}
.grey {
    filter: grayscale(1);
}
.money {
    font-size: 38px;
    font-weight: 600;
    letter-spacing: -0.045em;
    line-height: 1;
}
.small {
    margin-top: auto;
    color: #b8c4e4;
    font-size: 15.5px;
}
@media (max-width: 1020px) {
    .board {
        grid-template-columns: 1fr 1fr;
    }
    .wide {
        grid-column: 1 / -1;
    }
    .api {
        grid-template-columns: minmax(0, 1fr);
    }
    .main {
        grid-column: 1 / -1;
        min-height: 400px;
    }
}
@media (max-width: 620px) {
    .board {
        grid-template-columns: minmax(0, 1fr);
    }
}
</style>
