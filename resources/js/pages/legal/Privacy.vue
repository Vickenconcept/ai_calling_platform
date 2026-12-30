<script setup lang="ts">
import LegalPage from '@/components/LegalPage.vue';

defineProps<{ company: string; email: string | null }>();
</script>

<template>
    <LegalPage title="Privacy policy" updated="17 December 2026">
        <section>
            <h2>Who we are</h2>
            <p>
                {{ company }} runs this service: AI agents that make and answer
                phone calls for businesses, and reports on what was said.
            </p>
        </section>
        <section>
            <h2>Two kinds of people</h2>
            <p>
                If you hold an account, we decide how your account details are
                used.
            </p>
            <p>
                If a business using this service calls you, that business
                decides why you are called and what is done with what you say.
                We handle it on their behalf. Ask them, or us, and we will pass
                it on.
            </p>
        </section>
        <section>
            <h2>What is collected</h2>
            <ul>
                <li>
                    Account details: name, email, password (stored scrambled)
                    and sign-in security settings.
                </li>
                <li>
                    Business details you give: what you do, your agents and what
                    you teach them.
                </li>
                <li>
                    Contacts you add: names, phone numbers, companies, consent
                    and do-not-call records.
                </li>
                <li>
                    Calls: numbers, times, length, result, written transcript
                    and summary. A sound recording only when the business
                    switches recording on.
                </li>
                <li>
                    Payments: amount, date and reference. Card and bank details
                    are entered with the payment company and never reach us. If
                    you pay for a plan by card, we keep the last four digits and
                    a code that lets the payment company charge it again.
                </li>
                <li>
                    Technical records such as IP address and browser, to keep
                    accounts safe.
                </li>
            </ul>
        </section>
        <section>
            <h2>What it is used for</h2>
            <ul>
                <li>To make and answer calls and show their history.</li>
                <li>To bill for minutes and numbers.</li>
                <li>
                    To find complaints, requests and unanswered questions in
                    calls, and to answer your questions about them. An AI
                    service reads the transcripts for this. A business can
                    switch it off in Setup &amp; billing.
                </li>
                <li>
                    To send account messages, weekly reports and urgent call
                    alerts.
                </li>
                <li>To prevent abuse and meet legal duties.</li>
            </ul>
        </section>
        <section>
            <h2>Who else handles it</h2>
            <p>
                We do not sell personal information. Companies that help run the
                service receive only what their part needs:
            </p>
            <ul>
                <li>Voice AI: Retell AI, ElevenLabs and SignalWire.</li>
                <li>
                    Phone carriers that connect calls and supply numbers, such
                    as Zernio, SignalWire and Africa's Talking.
                </li>
                <li>AI reading and chat: OpenAI.</li>
                <li>Payments: Paystack.</li>
                <li>Hosting and email providers.</li>
            </ul>
        </section>
        <section>
            <h2>Outside your country</h2>
            <p>
                Some of these companies process information in other countries.
                By using the service you understand that call information
                travels there to be processed.
            </p>
        </section>
        <section>
            <h2>How long it is kept</h2>
            <p>
                While the account is open, or as long as the law requires. You
                can delete your login in Settings. To have a business's
                contacts, calls and transcripts erased, ask us.
            </p>
        </section>
        <section>
            <h2>Cookies</h2>
            <p>
                Only what the site needs: to keep you signed in and safe, and to
                remember your light or dark theme and menu. No advertising
                cookies.
            </p>
        </section>
        <section>
            <h2>Your rights</h2>
            <p>
                Under the Nigeria Data Protection Act 2023 and similar laws you
                can ask to see, correct or erase your information, object to its
                use, or withdraw consent. You can also complain to the Nigeria
                Data Protection Commission or your own regulator.
            </p>
            <p>
                If you were called and want no more calls, say so on the call:
                your number goes on that business's do-not-call list.
            </p>
        </section>
        <section>
            <h2>Contact</h2>
            <p>
                <template v-if="email"
                    >Email
                    <a
                        :href="`mailto:${email}`"
                        class="text-primary underline"
                        >{{ email }}</a>.</template
                ><template v-else
                    >Reach us through the support contact we gave you when you
                    joined.</template
                >
            </p>
        </section>
    </LegalPage>
</template>
