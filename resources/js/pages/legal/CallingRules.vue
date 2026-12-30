<script setup lang="ts">
import LegalPage from '@/components/LegalPage.vue';

defineProps<{ company: string; email: string | null }>();
</script>

<template>
    <LegalPage title="Calling rules" updated="30 December 2026">
        <section>
            <h2>Before you call anyone</h2>
            <ul>
                <li>
                    Only add people who agreed to hear from you by phone. Being
                    in your phone book is not the same as agreeing.
                </li>
                <li>
                    Keep a note of when and how they agreed. We store who
                    confirmed it in your account and on what day.
                </li>
                <li>Never buy or copy lists of numbers.</li>
            </ul>
        </section>
        <section>
            <h2>When someone says stop</h2>
            <p>
                Stop at once, for good. When a person asks our agent not to call
                again, their number goes on your Do Not Call list and we do not
                call it. Only take a number off that list if the person has told
                you they want calls again.
            </p>
        </section>
        <section>
            <h2>When to call</h2>
            <p>
                Call at reasonable hours where the person lives. Many countries
                set the hours for sales calls, and some do not allow them on
                Sundays or public holidays.
            </p>
        </section>
        <section>
            <h2>Be honest</h2>
            <ul>
                <li>Say which business is calling and why.</li>
                <li>
                    Never let an agent claim to be a human being, another
                    company or an authority.
                </li>
                <li>
                    Tell people when a call is recorded, where the law asks for
                    it.
                </li>
            </ul>
        </section>
        <section>
            <h2>The law where you are</h2>
            <p>
                Many countries have a national do-not-call register and rules on
                automated calls. Nigeria's is the 2442 Do Not Disturb service.
                You are responsible for following the rules where you and the
                people you call are. This page is a guide, not legal advice.
            </p>
            <p>
                We may pause an account that breaks these rules. See also our
                <a href="/terms" class="text-primary underline">terms</a>.
            </p>
        </section>
        <section v-if="email">
            <h2>Report a call</h2>
            <p>
                If you got a call you did not want, email
                <a :href="`mailto:${email}`" class="text-primary underline">{{
                    email
                }}</a>
                with your number and the time of the call.
            </p>
        </section>
    </LegalPage>
</template>
