<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { Bot, LayoutGrid, Megaphone, Menu, PhoneCall } from '@lucide/vue';
import { computed, onUnmounted } from 'vue';
import { useSidebar } from '@/components/ui/sidebar';
import { useCallingNav } from '@/composables/useCallingNav';

/** The phone's main navigation. Everything else is under "More", which opens the menu. */
const page = usePage();
const { base, isActive } = useCallingNav();
const { setOpenMobile } = useSidebar();

const tabs = computed(() => [
    {
        label: 'Home',
        href: `${base.value}/dashboard`,
        icon: LayoutGrid,
        active: isActive('/dashboard'),
    },
    {
        label: 'Agents',
        href: `${base.value}/calling/agents`,
        icon: Bot,
        active: isActive('/calling/agents'),
    },
    {
        label: 'Campaigns',
        href: `${base.value}/calling/campaigns`,
        icon: Megaphone,
        active: isActive('/calling/campaigns'),
    },
    {
        label: 'Calls',
        href: `${base.value}/calling/live`,
        icon: PhoneCall,
        active: isActive('/calling/live', '/calling/calls'),
    },
]);

// The menu would otherwise stay open over the page it just opened.
onUnmounted(router.on('navigate', () => setOpenMobile(false)));
</script>

<template>
    <nav
        v-if="page.props.currentTeam"
        aria-label="Main"
        class="fixed inset-x-0 bottom-0 z-30 grid grid-cols-5 border-t bg-card/95 pb-[env(safe-area-inset-bottom)] backdrop-blur-md md:hidden"
    >
        <Link
            v-for="tab in tabs"
            :key="tab.label"
            :href="tab.href"
            class="flex h-16 flex-col items-center justify-center gap-1 text-[11px] font-medium transition-colors"
            :class="tab.active ? 'text-primary' : 'text-muted-foreground'"
            :aria-current="tab.active ? 'page' : undefined"
        >
            <span
                class="flex h-7 w-12 items-center justify-center rounded-full transition-colors"
                :class="tab.active && 'bg-primary/10'"
                ><component :is="tab.icon" class="size-5"
            /></span>
            {{ tab.label }}
        </Link>
        <button
            type="button"
            class="flex h-16 flex-col items-center justify-center gap-1 text-[11px] font-medium text-muted-foreground"
            @click="setOpenMobile(true)"
        >
            <span class="flex h-7 w-12 items-center justify-center"
                ><Menu class="size-5"
            /></span>
            More
        </button>
    </nav>
</template>
