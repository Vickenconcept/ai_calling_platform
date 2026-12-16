<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import SiteFooter from '@/components/SiteFooter.vue';
import SiteHeader from '@/components/SiteHeader.vue';

defineProps<{ title: string; updated: string }>();
</script>

<template>
    <Head :title="title" />
    <div class="flex min-h-svh flex-col bg-background">
        <SiteHeader />
        <main
            class="mx-auto w-full max-w-3xl flex-1 space-y-7 px-5 py-10 [&_h2]:mb-2 [&_h2]:text-lg [&_h2]:font-semibold [&_li]:mt-1 [&_p]:mt-2 [&_p]:leading-relaxed [&_ul]:mt-2 [&_ul]:list-disc [&_ul]:pl-5"
        >
            <div>
                <h1 class="text-3xl font-bold tracking-tight">{{ title }}</h1>
                <p class="text-sm text-muted-foreground">
                    Last updated {{ updated }}
                </p>
            </div>
            <slot />
        </main>
        <SiteFooter />
    </div>
</template>
