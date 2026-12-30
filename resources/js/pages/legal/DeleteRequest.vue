<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import LegalPage from '@/components/LegalPage.vue';

defineProps<{ company: string; email: string | null; days: number }>();
const page = usePage();
</script>

<template>
    <LegalPage title="Delete your account" updated="30 December 2026">
        <section>
            <h2>In the phone app</h2>
            <p>
                Open {{ page.props.name }}, go to Settings, choose Delete
                account and confirm. You are signed out straight away.
            </p>
        </section>
        <section>
            <h2>Without the app</h2>
            <p>
                <template v-if="email"
                    >Email
                    <a
                        :href="`mailto:${email}?subject=Delete%20my%20account`"
                        class="text-primary underline"
                        >{{ email }}</a
                    >
                    from the address you signed up with and ask us to delete
                    your account.</template
                ><template v-else
                    >Log in on this website, open Settings and choose Delete
                    account.</template
                >
            </p>
        </section>
        <section>
            <h2>What is deleted</h2>
            <ul>
                <li>Your name, email, phone number and password.</li>
                <li>
                    Every workspace you own, with its agents, contacts, calls,
                    transcripts and appointments. This happens within
                    {{ days }} days.
                </li>
                <li>
                    If you delete your account on this website, a workspace you
                    share with other people stays with them. Delete the
                    workspace first if you want it gone.
                </li>
                <li>
                    Sound recordings are stored by our phone call provider. We
                    have them removed when you ask us to.
                </li>
                <li>
                    You leave workspaces that belong to other people. Their
                    records stay with them.
                </li>
            </ul>
        </section>
        <section>
            <h2>Before you delete</h2>
            <p>
                Credit you have not used is lost. If you pay every month for a
                phone number of your own, remove the number first.
            </p>
            <p>
                We keep payment records for as long as tax law asks us to. If a
                business called you and you want what it holds about you
                deleted, ask that business, or ask us to pass it on.
            </p>
        </section>
    </LegalPage>
</template>
