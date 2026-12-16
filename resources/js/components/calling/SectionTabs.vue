<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { useCallingNav } from '@/composables/useCallingNav';
import type { Tab } from '@/composables/useCallingNav';

defineProps<{ tabs: Tab[] }>();
const { isActive, path } = useCallingNav();
</script>

<template>
    <nav
        class="inline-flex max-w-full [scrollbar-width:none] gap-1 overflow-x-auto rounded-full border bg-card/70 p-1 shadow-sm backdrop-blur"
    >
        <Link
            v-for="t in tabs"
            :key="t.href"
            :href="t.href"
            class="rounded-full px-3 py-1.5 text-xs font-medium whitespace-nowrap transition-all duration-200 sm:px-4 sm:text-sm"
            :class="
                (t.exact ? path === t.match : isActive(t.match))
                    ? 'bg-primary text-primary-foreground shadow-md shadow-primary/30'
                    : 'text-muted-foreground hover:bg-accent hover:text-foreground'
            "
        >
            {{ t.label }}
        </Link>
    </nav>
</template>
