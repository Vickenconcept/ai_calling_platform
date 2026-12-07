<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Moon, Sun } from '@lucide/vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import CountrySelect from '@/components/calling/CountrySelect.vue';
import { Button } from '@/components/ui/button';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useAppearance } from '@/composables/useAppearance';
import { useRegion } from '@/composables/useRegion';
import { useTeamUrl } from '@/composables/useTeamUrl';
import type { BreadcrumbItem } from '@/types';

withDefaults(defineProps<{ breadcrumbs?: BreadcrumbItem[] }>(), {
    breadcrumbs: () => [],
});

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
        class="sticky top-0 z-20 flex h-16 shrink-0 items-center justify-between gap-2 border-b border-sidebar-border/70 bg-background/80 px-6 backdrop-blur-md md:px-4"
    >
        <div class="flex items-center gap-2">
            <SidebarTrigger class="-ml-1" />
            <Breadcrumbs
                v-if="breadcrumbs && breadcrumbs.length > 0"
                :breadcrumbs="breadcrumbs"
            />
        </div>
        <div class="flex items-center gap-2">
            <CountrySelect
                v-if="countries.length"
                :model-value="country ?? ''"
                class="w-48"
                @update:model-value="saveCountry"
            />
            <Button
                variant="outline"
                size="icon"
                class="rounded-full"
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
