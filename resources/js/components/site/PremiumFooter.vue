<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    ArrowUp,
    Mail,
    ShieldCheck,
    Wallet,
    Globe,
    PhoneCall,
} from '@lucide/vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { callingRules, home, login, privacy, register, terms } from '@/routes';

defineProps<{ supportEmail: string | null; payWith: string[] }>();
const page = usePage();
const year = new Date().getFullYear();
const top = () => window.scrollTo({ top: 0, behavior: 'smooth' });
</script>

<template>
    <footer class="foot">
        <div class="cols">
            <div class="about">
                <Link :href="home()" class="logo"
                    ><span><AppLogoIcon class="size-6" /></span
                    >{{ page.props.name }}</Link
                >
                <p>
                    AI agents that phone your customers, answer when they ring
                    back, and tell you what they said.
                </p>
                <ul class="badges">
                    <li><ShieldCheck class="size-4" />Do-not-call respected</li>
                    <li><Globe class="size-4" />Nigeria and beyond</li>
                    <li v-if="payWith.length">
                        <Wallet class="size-4" />Pay with
                        {{ payWith.join(' or ') }}
                    </li>
                </ul>
            </div>

            <nav aria-label="Product">
                <h3>Product</h3>
                <a href="#talks">See a call</a>
                <a href="#learns">Command Center</a>
                <a href="#control">Control</a>
                <a href="#price">Price</a>
            </nav>
            <nav aria-label="Account">
                <h3>Account</h3>
                <Link :href="register()">Create an account</Link>
                <Link :href="login()">Log in</Link>
            </nav>
            <nav aria-label="Legal and help">
                <h3>Company</h3>
                <Link :href="privacy()">Privacy</Link>
                <Link :href="terms()">Terms</Link>
                <Link :href="callingRules()">Calling rules</Link>
                <a
                    v-if="supportEmail"
                    :href="`mailto:${supportEmail}`"
                    class="mail"
                    ><Mail class="size-4" />{{ supportEmail }}</a
                >
            </nav>
        </div>

        <p class="giant" aria-hidden="true">
            <PhoneCall class="spark" />{{ page.props.name }}
        </p>

        <div class="base">
            <p>© {{ year }} {{ page.props.name }}. All rights reserved.</p>
            <button type="button" @click="top">
                Back to top <ArrowUp class="size-4" />
            </button>
        </div>
    </footer>
</template>

<style scoped>
.foot {
    --g: max(22px, calc((100vw - 1240px) / 2));
    position: relative;
    overflow: hidden;
    border-top: 1px solid #ffffff14;
    background: #070d24;
    color: #9fadd6;
    font-size: 15.5px;
}
.cols {
    display: grid;
    grid-template-columns: 1.7fr repeat(3, 1fr);
    gap: 36px;
    padding: 84px var(--g) 40px;
}
.logo {
    display: inline-flex;
    align-items: center;
    gap: 12px;
    color: #fff;
    font-size: 18px;
    font-weight: 600;
}
.logo span {
    display: grid;
    width: 38px;
    height: 38px;
    place-items: center;
    border-radius: 11px;
    background: #2547d9;
}
.about p {
    max-width: 38ch;
    margin-top: 18px;
    line-height: 1.6;
}
.badges {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 22px;
}
.badges li {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 7px 13px 7px 11px;
    border: 1px solid #ffffff1f;
    border-radius: 30px;
    color: #cfd9f6;
    font-size: 13.5px;
}
.badges svg {
    color: #6fe0b8;
}
nav {
    display: grid;
    align-content: start;
    justify-items: start;
    gap: 13px;
}
h3 {
    margin-bottom: 6px;
    color: #fff;
    font-size: 15px;
    font-weight: 600;
}
nav a {
    transition:
        color 0.2s,
        transform 0.2s;
}
nav a:hover {
    color: #fff;
    transform: translateX(3px);
}
.mail {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    overflow-wrap: anywhere;
}
.giant {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 0.25em;
    margin-top: 10px;
    padding-inline: var(--g);
    background: linear-gradient(#ffffff24, #ffffff03);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
    font-family: 'Bricolage Grotesque', 'Onest', sans-serif;
    font-size: clamp(30px, 8.2vw, 128px);
    font-weight: 700;
    letter-spacing: -0.055em;
    line-height: 1.1;
    white-space: nowrap;
}
.spark {
    width: 0.55em;
    height: 0.55em;
    color: #ffffff1c;
}
.base {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    margin-inline: var(--g);
    padding-block: 22px 28px;
    border-top: 1px solid #ffffff17;
    font-size: 14px;
}
.base button {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 8px 14px;
    border: 1px solid #ffffff24;
    border-radius: 30px;
    color: #cfd9f6;
    transition: background-color 0.2s;
}
.base button:hover {
    background: #ffffff14;
}
@media (max-width: 900px) {
    .cols {
        grid-template-columns: 1fr 1fr;
        padding-top: 60px;
    }
    .about {
        grid-column: 1 / -1;
    }
}
</style>
