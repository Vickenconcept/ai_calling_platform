<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { BadgeCheck } from '@lucide/vue';
import { dollars } from '@/lib/plans';
import type { PlanOffer } from '@/lib/plans';

/** The monthly plans on the home page. */
defineProps<{ plans: PlanOffer[]; href: string; label: string }>();
</script>

<template>
    <div class="plans">
        <article
            v-for="p in plans"
            :key="p.id"
            class="plan"
            :class="{ top: p.highlighted }"
        >
            <div class="head">
                <h3>{{ p.name }}</h3>
                <span v-if="p.highlighted">Most popular</span>
            </div>
            <p v-if="p.description" class="what">{{ p.description }}</p>
            <p class="price">
                <b>{{ dollars(p.price_cents) }}</b> a month
            </p>
            <p class="credit">
                <template v-if="p.minutes"
                    >About {{ p.minutes.toLocaleString('en') }} call
                    minutes</template
                ><template v-else
                    >{{ dollars(p.credit_cents) }} call credit</template
                >
                every month
            </p>
            <Link :href="href" class="choose">{{ label }}</Link>
            <ul>
                <li>
                    <BadgeCheck class="size-5" />{{
                        dollars(p.per_minute_cents)
                    }}
                    for each minute started
                </li>
                <li v-for="o in p.offers" :key="o">
                    <BadgeCheck class="size-5" />{{ o }}
                </li>
            </ul>
        </article>
    </div>
</template>

<style scoped>
.plans {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 20px;
}
.plan {
    display: flex;
    flex: 1 1 290px;
    flex-direction: column;
    max-width: 390px;
    padding: 32px;
    border-radius: 24px;
    background: #fff;
    box-shadow: 0 30px 60px -48px #0b153580;
}
.plan.top {
    background: #0b1535;
    color: #fff;
}
.head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}
.head span {
    padding: 5px 12px;
    border-radius: 20px;
    background: #2f5bea;
    font-size: 13.5px;
    font-weight: 500;
}
h3 {
    font-family: 'Bricolage Grotesque', 'Onest', sans-serif;
    font-size: 24px;
    font-weight: 600;
    letter-spacing: -0.02em;
}
.what {
    margin-top: 8px;
}
.what,
.price,
li {
    color: #59637f;
}
.price {
    margin-top: 24px;
}
.price b {
    margin-right: 4px;
    color: #0b1535;
    font-size: 52px;
    font-weight: 600;
    letter-spacing: -0.045em;
    line-height: 1;
}
.credit {
    margin-top: 10px;
    font-weight: 500;
}
.top :is(.what, .price, li) {
    color: #b8c4e4;
}
.top .price b {
    color: #fff;
}
.choose {
    display: grid;
    min-height: 52px;
    margin-block: 26px;
    border-radius: 14px;
    background: #e6ecff;
    color: #2547d9;
    font-weight: 600;
    place-items: center;
    transition: background-color 0.2s;
}
.choose:hover {
    background: #d5dfff;
}
.top .choose {
    background: #2f5bea;
    color: #fff;
}
.top .choose:hover {
    background: #4a72f5;
}
ul {
    display: grid;
    gap: 13px;
}
li {
    display: flex;
    gap: 11px;
    line-height: 1.45;
}
li svg {
    flex: none;
    margin-top: 1px;
    color: #17a884;
}
.top li svg {
    color: #6fe0b8;
}
</style>
