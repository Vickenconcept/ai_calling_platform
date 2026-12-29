<script setup lang="ts">
import type { Component } from 'vue';

defineProps<{
    icon: Component;
    eyebrow: string;
    title: string;
    /** The end of the headline, in colour. */
    accent: string;
    text: string;
    /** On a dark band. */
    dark?: boolean;
}>();
</script>

<template>
    <header class="head" :class="{ 'on-ink': dark }">
        <p class="eyebrow">
            <span><component :is="icon" class="size-4" /></span>{{ eyebrow }}
        </p>
        <h2>
            {{ title }} <em>{{ accent }}</em>
        </h2>
        <p class="text">{{ text }}</p>
    </header>
</template>

<style scoped>
.head {
    display: grid;
    justify-items: center;
    margin-bottom: clamp(40px, 4.6vw, 66px);
    text-align: center;
}
.eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 20px;
    padding: 6px 16px 6px 7px;
    border-radius: 40px;
    background: #fff;
    box-shadow:
        0 0 0 1px #2547d921,
        0 12px 28px -18px #2547d9b3;
    color: #2547d9;
    font-size: 14.5px;
    font-weight: 600;
}
.eyebrow span {
    display: grid;
    width: 28px;
    height: 28px;
    place-items: center;
    border-radius: 50%;
    background: #2547d9;
    color: #fff;
}
h2 {
    max-width: 17ch;
    font-family: 'Bricolage Grotesque', 'Onest', sans-serif;
    font-size: clamp(36px, 4.6vw, 66px);
    font-weight: 700;
    letter-spacing: -0.035em;
    line-height: 1.02;
    text-wrap: balance;
}
h2 em {
    background: linear-gradient(90deg, #2547d9, #12a98a);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
    font-style: normal;
}
.on-ink h2 em {
    background-image: linear-gradient(90deg, #7ea2ff, #6fe0b8);
}
.text {
    max-width: 58ch;
    margin-top: 18px;
    color: #58617a;
    font-size: 18px;
    line-height: 1.55;
}
.on-ink .eyebrow {
    background: #ffffff14;
    box-shadow: 0 0 0 1px #ffffff26;
    color: #cfdcff;
}
.on-ink .text {
    color: #b8c4e4;
}
</style>
