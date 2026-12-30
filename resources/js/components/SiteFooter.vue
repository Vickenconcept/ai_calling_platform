<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { callingRules, privacy, terms } from '@/routes';

const page = usePage();
const year = new Date().getFullYear();
</script>

<template>
    <footer class="border-t">
        <div
            class="mx-auto flex w-full max-w-6xl flex-wrap items-center justify-between gap-3 px-5 py-6 text-sm text-muted-foreground"
        >
            <p>© {{ year }} {{ page.props.name }}</p>
            <nav class="flex gap-5">
                <Link :href="privacy()" class="hover:text-foreground"
                    >Privacy</Link
                >
                <Link :href="terms()" class="hover:text-foreground">Terms</Link>
                <Link :href="callingRules()" class="hover:text-foreground"
                    >Calling rules</Link
                >
            </nav>
        </div>
    </footer>
</template>
