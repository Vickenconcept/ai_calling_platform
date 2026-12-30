<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { Moon, Sun } from '@lucide/vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import AlertsBell from '@/components/calling/AlertsBell.vue';
import CountrySelect from '@/components/calling/CountrySelect.vue';
import CreditPill from '@/components/calling/CreditPill.vue';
import { Button } from '@/components/ui/button';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useAppearance } from '@/composables/useAppearance';
import { useRegion } from '@/composables/useRegion';
import { useTeamUrl } from '@/composables/useTeamUrl';
import type { BreadcrumbItem } from '@/types';

withDefaults(defineProps<{ breadcrumbs?: BreadcrumbItem[] }>(), {
    breadcrumbs: () => [],
});

const page = usePage();
const { resolvedAppearance, updateAppearance } = useAppearance();
const { countries, saved, country } = useRegion();
const { teamUrl } = useTeamUrl();

const saveCountry = (code: string) => {
    if (!code || code === saved.value) {
        return;
    }

    router.put(
        teamUrl('/calling/settings'),
        { country: code },
        { preserveScroll: true },
    );
};
</script>

<template>
    <header
        class="sticky top-0 z-20 flex h-[calc(3.5rem+env(safe-area-inset-top))] shrink-0 items-center justify-between gap-2 border-b bg-background px-4 pt-[env(safe-area-inset-top)] md:px-6"
    >
        <div class="flex min-w-0 items-center gap-2 overflow-hidden">
            <SidebarTrigger class="-ml-1 hidden md:inline-flex" />
            <Breadcrumbs
                v-if="breadcrumbs && breadcrumbs.length > 0"
                :breadcrumbs="breadcrumbs"
            />
        </div>
        <div class="flex shrink-0 items-center gap-1 sm:gap-2">
            <CreditPill />
            <AlertsBell v-if="page.props.currentTeam" />
            <CountrySelect
                v-if="countries.length"
                :model-value="country ?? ''"
                class="hidden w-36 sm:block sm:w-48"
                @update:model-value="saveCountry"
            />
            <Button
                variant="ghost"
                size="icon"
                aria-label="Toggle theme"
                @click="
                    updateAppearance(
                        resolvedAppearance === 'dark' ? 'light' : 'dark',
                    )
                "
            >
                <Sun v-if="resolvedAppearance === 'dark'" class="size-4" />
                <Moon v-else class="size-4" />
            </Button>
        </div>
    </header>
</template>
