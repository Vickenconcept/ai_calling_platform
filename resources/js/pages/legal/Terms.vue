<script setup lang="ts">
import LegalPage from '@/components/LegalPage.vue';

defineProps<{ company: string; email: string | null }>();
</script>

<template>
    <LegalPage title="Terms of use" updated="30 December 2026">
        <section>
            <h2>The service</h2>
            <p>
                {{ company }} provides AI agents that make and answer phone
                calls, and reports about those calls. By creating an account you
                agree to these terms.
            </p>
        </section>
        <section>
            <h2>Your account</h2>
            <p>
                Give true details, keep your password safe, and be responsible
                for what is done under your account.
            </p>
        </section>
        <section>
            <h2>Calling people properly</h2>
            <p>You decide who is called, so you must:</p>
            <ul>
                <li>
                    Only call people you are allowed to call, with their consent
                    where the law asks for it.
                </li>
                <li>Stop calling anyone who asks you to.</li>
                <li>
                    Tell people when a call is recorded or read by AI, where the
                    law requires it.
                </li>
                <li>
                    Keep to calling hours and telemarketing rules where you and
                    they are.
                </li>
                <li>
                    Never use the service for fraud, harassment, pretending to
                    be someone else, or anything unlawful.
                </li>
            </ul>
        </section>
        <section>
            <h2>What AI can get wrong</h2>
            <p>
                Agents, transcripts, reports and answers are produced by
                computers and can be mistaken. Check anything that matters. The
                service is not for emergencies and gives no medical, legal or
                financial advice.
            </p>
        </section>
        <section>
            <h2>Price and payment</h2>
            <p>
                Calls are paid for in advance, from the credit that comes with a
                monthly plan or credit you buy, and are billed per started
                minute at the price shown in your account. A number of your own
                is charged monthly. A free trial ends on its date or when its
                minutes are used.
            </p>
            <p>
                A plan is paid for one month at a time. If you pay by card, that
                card is charged the same amount every month until you stop the
                plan on your billing page. We email you before each charge. When
                you stop, the plan works until the end of the month you paid
                for. Plan credit you have not used ends with the month unless
                your plan says it is kept. Extra credit you buy does not end
                with the month.
            </p>
            <p>
                If you think you were charged wrongly, tell us and we will put
                it right. Requests to refund unused credit are considered
                individually, and nothing here removes rights the law gives you.
            </p>
        </section>
        <section>
            <h2>Numbers</h2>
            <p>
                A shared number is used by other accounts too, so it can be
                busy, and it may change. Numbers depend on carriers and their
                rules.
            </p>
        </section>
        <section>
            <h2>Stopping</h2>
            <p>
                You can stop using the service at any time. We may pause or
                close an account that breaks these terms, puts others at risk or
                leaves charges unpaid.
            </p>
        </section>
        <section>
            <h2>Our responsibility</h2>
            <p>
                We work to keep the service running but cannot promise it never
                fails. As far as the law allows, we are not liable for indirect
                loss such as lost profit, and our total liability is limited to
                what you paid us in the three months before the claim.
            </p>
        </section>
        <section>
            <h2>Law and changes</h2>
            <p>
                Nigerian law applies. We may update these terms and will show
                the new date here. See also our
                <a href="/privacy" class="text-primary underline"
                    >privacy policy</a
                >.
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
