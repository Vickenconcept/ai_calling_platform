<script setup lang="ts">
/** Behind the first screen: voices drifting past, and a ring going out from the phone. */
const wave = (height: number) =>
    `M0 150 Q150 ${150 - height} 300 150 T600 150 T900 150 T1200 150 T1500 150 T1800 150 T2100 150 T2400 150`;
// Each line: how tall it swings, its colour, and how long one pass takes.
const lines = [
    [120, '#4d74ff', 26],
    [80, '#6fe0b8', 19],
    [150, '#8f6bf0', 34],
] as const;
</script>

<template>
    <div class="backdrop" aria-hidden="true">
        <div class="rings">
            <i v-for="n in 3" :key="n" :style="{ '--n': n }" />
        </div>
        <svg
            v-for="[height, colour, seconds] in lines"
            :key="colour"
            viewBox="0 0 2400 300"
            preserveAspectRatio="none"
            :style="{ '--time': `${seconds}s` }"
        >
            <path :d="wave(height)" :stroke="colour" />
        </svg>
    </div>
</template>

<style scoped>
.backdrop {
    position: absolute;
    inset: 0;
    overflow: hidden;
    pointer-events: none;
}
svg {
    position: absolute;
    bottom: 0;
    left: 0;
    width: 200%;
    height: 24%;
    opacity: 0.38;
    animation: drift var(--time) linear infinite;
}
path {
    fill: none;
    stroke-width: 2;
    vector-effect: non-scaling-stroke;
}
/* Half the width is a whole number of waves, so the loop has no seam. */
@keyframes drift {
    to {
        transform: translateX(-50%);
    }
}
.rings {
    position: absolute;
    top: 52%;
    left: 70%;
}
.rings i {
    position: absolute;
    width: 420px;
    height: 420px;
    margin: -210px;
    border: 1px solid #7ea2ff;
    border-radius: 50%;
    opacity: 0;
    animation: ring 9s calc(var(--n) * -3s) ease-out infinite;
}
@keyframes ring {
    from {
        opacity: 0.4;
        transform: scale(0.7);
    }
    to {
        opacity: 0;
        transform: scale(2.3);
    }
}
@media (max-width: 1020px) {
    .rings {
        left: 50%;
        top: 70%;
    }
}
@media (prefers-reduced-motion: reduce) {
    svg,
    .rings i {
        animation: none;
    }
}
</style>
