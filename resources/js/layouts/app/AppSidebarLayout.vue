<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { useMediaQuery } from '@vueuse/core';
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import MobileTabBar from '@/components/MobileTabBar.vue';
import { Toaster } from '@/components/ui/sonner';
import { useFlash } from '@/composables/useFlash';
import type { BreadcrumbItem } from '@/types';

type Props = {
    breadcrumbs?: BreadcrumbItem[];
};

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});

useFlash();
// Messages drop from the top on a phone, clear of the tab bar.
const isPhone = useMediaQuery('(max-width: 767px)');
const page = usePage();
const stopImpersonating = () => router.post('/impersonation/stop');
</script>

<template>
    <AppShell variant="sidebar">
        <AppSidebar />
        <AppContent
            variant="sidebar"
            class="min-w-0 overflow-x-clip pb-[calc(4rem+env(safe-area-inset-bottom))] md:pb-0"
        >
            <AppSidebarHeader :breadcrumbs="breadcrumbs" />
            <div
                v-if="page.props.impersonating"
                class="flex flex-wrap items-center justify-between gap-2 bg-amber-500/15 px-6 py-2 text-sm"
            >
                <span
                    >You are signed in as
                    <strong>{{ page.props.auth.user.email }}</strong></span
                >
                <button
                    type="button"
                    class="font-semibold underline"
                    @click="stopImpersonating"
                >
                    Back to my account
                </button>
            </div>
            <slot />
        </AppContent>
        <MobileTabBar />
        <Toaster :position="isPhone ? 'top-center' : 'bottom-right'" />
    </AppShell>
</template>
