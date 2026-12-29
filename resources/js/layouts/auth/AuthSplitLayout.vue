<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowUpRight, Globe, ShieldCheck, Wallet } from '@lucide/vue';
import { computed } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import AuthAside from '@/components/site/AuthAside.vue';
import PhoneBackdrop from '@/components/site/PhoneBackdrop.vue';
import { home, login, privacy, register, terms } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();

const page = usePage();
const joining = computed(() => page.component === 'auth/Register');
const signingIn = computed(() => page.component === 'auth/Login');
const year = new Date().getFullYear();
</script>

<template>
    <div class="shell">
        <aside class="show">
            <PhoneBackdrop />
            <Link :href="home()" class="brand">
                <span><AppLogoIcon class="size-5 fill-current" /></span>
                {{ page.props.name }}
            </Link>
            <AuthAside :joining="joining" />
            <ul>
                <li><ShieldCheck class="size-4" />Do-not-call respected</li>
                <li><Globe class="size-4" />Nigeria and beyond</li>
                <li><Wallet class="size-4" />Pay as you go</li>
            </ul>
        </aside>

        <main class="side">
            <header>
                <Link :href="home()" class="brand small">
                    <span><AppLogoIcon class="size-5 fill-current" /></span>
                    {{ page.props.name }}
                </Link>
                <p v-if="joining || signingIn">
                    <span>{{
                        joining ? 'Already have an account?' : 'New here?'
                    }}</span>
                    <Link :href="joining ? login() : register()"
                        >{{ joining ? 'Log in' : 'Create account' }}
                        <ArrowUpRight class="size-4"
                    /></Link>
                </p>
            </header>

            <div class="form">
                <p class="eyebrow">
                    {{ joining ? 'Get started' : 'Your account' }}
                </p>
                <h1>{{ title }}</h1>
                <p class="about">{{ description }}</p>
                <slot />
            </div>

            <footer>
                <span>© {{ year }} {{ page.props.name }}</span>
                <span
                    ><Link :href="terms()">Terms</Link
                    ><Link :href="privacy()">Privacy</Link></span
                >
            </footer>
        </main>
    </div>
</template>

<style scoped>
.shell {
    display: grid;
    min-height: 100svh;
    grid-template-columns: minmax(0, 1.08fr) minmax(0, 0.92fr);
}
.show {
    position: sticky;
    top: 0;
    display: flex;
    height: 100svh;
    flex-direction: column;
    gap: 20px;
    padding: 26px clamp(24px, 4vw, 56px);
    overflow: hidden;
    background:
        radial-gradient(60% 46% at 60% 62%, #2f5bea59, #2f5bea00),
        radial-gradient(44% 34% at 4% 8%, #7b4fe040, #7b4fe000),
        radial-gradient(40% 30% at 92% 96%, #17a8842b, #17a88400), #0b1535;
    color: #fff;
}
/* The words and the call stay in front of the turning phone. */
.show > :not(.backdrop) {
    position: relative;
    z-index: 1;
}
.brand {
    display: inline-flex;
    align-self: flex-start;
    align-items: center;
    gap: 11px;
    font-weight: 600;
}
.brand span {
    display: grid;
    width: 36px;
    height: 36px;
    place-items: center;
    border-radius: 11px;
    background: #2547d9;
    color: #fff;
}
.show ul {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 8px 22px;
    color: #9fadd6;
    font-size: 13.5px;
}
.show li {
    display: flex;
    align-items: center;
    gap: 7px;
}

.side {
    display: flex;
    min-width: 0;
    flex-direction: column;
    padding: 22px clamp(20px, 4vw, 56px);
    background: var(--background);
    /* The landing page's blue for buttons, links and focus on these screens. */
    --primary: #2547d9;
    --primary-foreground: #fff;
    --ring: #2547d9;
}
.side header {
    display: flex;
    min-height: 40px;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}
.side header p {
    display: flex;
    margin-left: auto;
    align-items: center;
    gap: 12px;
    color: var(--muted-foreground);
    font-size: 14.5px;
}
.side header a:not(.brand) {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 14px 8px 16px;
    border: 1px solid var(--border);
    border-radius: 11px;
    color: var(--foreground);
    font-weight: 500;
}
.side header a:not(.brand):hover {
    border-color: #2547d9;
    color: #2547d9;
}
.small {
    display: none;
}
.form {
    width: min(420px, 100%);
    margin: auto;
    padding-block: 36px;
}
.eyebrow {
    color: #2547d9;
    font-size: 14px;
    font-weight: 600;
}
h1 {
    margin-top: 6px;
    font-family: 'Bricolage Grotesque', 'Onest', sans-serif;
    font-size: clamp(32px, 3vw, 42px);
    font-weight: 700;
    letter-spacing: -0.03em;
    line-height: 1.08;
}
.about {
    margin: 10px 0 28px;
    color: var(--muted-foreground);
}
.form :deep([data-slot='input']) {
    height: 48px;
    border-radius: 12px;
    font-size: 15px;
}
.form :deep([data-slot='button']) {
    height: 48px;
    border-radius: 12px;
    font-size: 15.5px;
}
footer {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    gap: 10px;
    color: var(--muted-foreground);
    font-size: 13.5px;
}
footer a {
    margin-left: 18px;
}
footer a:hover {
    color: var(--foreground);
}

/* A laptop screen: everything a little closer, so the form is seen whole. */
@media (max-height: 760px) {
    .form {
        padding-block: 18px;
    }
    .about {
        margin: 6px 0 20px;
    }
    .form :deep(form),
    .form :deep(form > .grid) {
        gap: 16px;
    }
    .form :deep([data-slot='input']),
    .form :deep([data-slot='button']) {
        height: 44px;
    }
}

@media (max-width: 1023px) {
    .shell {
        grid-template-columns: minmax(0, 1fr);
    }
    .show {
        display: none;
    }
    .small {
        display: inline-flex;
    }
    .side header p span {
        display: none;
    }
}
</style>
