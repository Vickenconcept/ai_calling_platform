<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { Button } from '@/components/ui/button';
import { dashboard, home, login, register } from '@/routes';

const page = usePage();
const app = computed(() =>
    page.props.currentTeam ? dashboard(page.props.currentTeam.slug).url : null,
);
</script>

<template>
    <header
        class="mx-auto flex w-full max-w-6xl items-center justify-between gap-3 px-5 py-4"
    >
        <Link :href="home()" class="flex min-w-0 items-center gap-2.5">
            <span
                class="grid size-9 shrink-0 place-items-center rounded-xl bg-gradient-to-br from-sky-400 to-indigo-600 text-white shadow-lg shadow-indigo-500/30"
                ><AppLogoIcon class="size-6"
            /></span>
            <span class="truncate font-semibold">{{ page.props.name }}</span>
        </Link>
        <nav class="flex shrink-0 items-center gap-2">
            <Button v-if="app" as-child class="rounded-full">
                <Link :href="app">Dashboard</Link>
            </Button>
            <template v-else>
                <Button as-child variant="ghost" class="rounded-full">
                    <Link :href="login()">Log in</Link>
                </Button>
                <Button as-child class="rounded-full">
                    <Link :href="register()">Start free</Link>
                </Button>
            </template>
        </nav>
    </header>
</template>
