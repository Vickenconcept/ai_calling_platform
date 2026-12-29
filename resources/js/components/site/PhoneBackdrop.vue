<script setup lang="ts">
import { Phone } from '@lucide/vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { faces } from '@/lib/faces';

/** A phone turning slowly in the dark behind the account panel. Decoration only, drawn without an image file. */
const slices = 11;
</script>

<template>
    <div class="backdrop" aria-hidden="true">
        <div class="tilt">
            <div class="spin">
                <!-- The thickness of the body -->
                <i
                    v-for="n in slices"
                    :key="n"
                    class="edge"
                    :style="{ transform: `translateZ(${(n - 6) * 1.7}px)` }"
                />

                <div class="face front">
                    <span class="notch" />
                    <p class="small">Incoming call</p>
                    <span class="caller"
                        ><b /><b /><b /><img :src="faces.ada" alt=""
                    /></span>
                    <p class="who">Ada</p>
                    <p class="small">Grace Clinic</p>
                    <span class="answer"><Phone class="size-6" /></span>
                </div>

                <div class="face rear">
                    <span class="lenses"><b /><b /><b /></span>
                    <AppLogoIcon class="mark size-14 fill-current" />
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.backdrop {
    position: absolute;
    top: 50%;
    right: -7%;
    width: min(360px, 44svh);
    aspect-ratio: 0.5;
    opacity: 0.42;
    perspective: 1500px;
    pointer-events: none;
    translate: 0 -50%;
}
.tilt,
.spin {
    position: absolute;
    inset: 0;
    transform-style: preserve-3d;
}
.tilt {
    transform: rotateX(6deg) rotateZ(11deg);
}
.spin {
    animation: spin 18s linear infinite;
}
@keyframes spin {
    from {
        transform: rotateY(-28deg);
    }
    to {
        transform: rotateY(332deg);
    }
}
.edge,
.face {
    position: absolute;
    inset: 0;
    border-radius: 46px;
}
.edge {
    border: 3px solid #4a5a9a;
    background: #1a2450;
}
.face {
    border: 2px solid #8fa3e8;
    backface-visibility: hidden;
}
.front {
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: 64px 20px 40px;
    background: linear-gradient(165deg, #3052c9, #101b45 62%);
    box-shadow: inset 0 0 0 9px #070b1d;
    transform: translateZ(10px);
}
.rear {
    display: grid;
    place-items: center;
    background: linear-gradient(150deg, #5468b4, #18234d 45%, #2c3b7a);
    transform: rotateY(180deg) translateZ(10px);
}
.notch {
    position: absolute;
    top: 20px;
    width: 34%;
    height: 22px;
    border-radius: 20px;
    background: #070b1d;
}
.small {
    color: #c4d0ff;
    font-size: 14px;
}
.caller {
    position: relative;
    display: grid;
    width: 38%;
    margin: 18% 0 8%;
}
.caller img {
    position: relative;
    width: 100%;
    border-radius: 50%;
}
.caller b {
    position: absolute;
    inset: 0;
    border: 2px solid #ffffffaa;
    border-radius: 50%;
    animation: ring 2.4s ease-out infinite;
}
.caller b:nth-child(2) {
    animation-delay: -0.8s;
}
.caller b:nth-child(3) {
    animation-delay: -1.6s;
}
@keyframes ring {
    to {
        opacity: 0;
        transform: scale(2.1);
    }
}
.who {
    font-size: 30px;
    font-weight: 600;
}
.answer {
    display: grid;
    width: 62px;
    height: 62px;
    margin-top: auto;
    place-items: center;
    border-radius: 50%;
    background: #1fbf7a;
}
.lenses {
    position: absolute;
    top: 26px;
    left: 24px;
    display: grid;
    grid-template-columns: repeat(2, 34px);
    gap: 10px;
    padding: 13px;
    border-radius: 26px;
    background: #0b1233aa;
}
.lenses b {
    height: 34px;
    border: 5px solid #5a6cb8;
    border-radius: 50%;
    background: #05081a;
}
.mark {
    color: #c4d0ff;
}
@media (prefers-reduced-motion: reduce) {
    .spin,
    .caller b {
        animation: none;
    }
    .spin {
        transform: rotateY(-28deg);
    }
}
</style>
