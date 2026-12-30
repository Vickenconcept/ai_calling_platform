<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { drawIcon } from '@/lib/drawIcon';
import type { NavItem } from '@/types';

withDefaults(defineProps<{ items: NavItem[]; label?: string }>(), {
    label: 'Platform',
});

const { isCurrentUrl } = useCurrentUrl();
</script>

<template>
    <SidebarGroup class="px-2 py-1">
        <SidebarGroupLabel
            class="text-[11px] font-semibold tracking-widest text-muted-foreground/80 uppercase"
            >{{ label }}</SidebarGroupLabel
        >
        <SidebarMenu>
            <SidebarMenuItem v-for="item in items" :key="item.title">
                <SidebarMenuButton
                    as-child
                    :is-active="item.isActive ?? isCurrentUrl(item.href)"
                    :tooltip="item.title"
                    class="h-10 gap-3 rounded-lg data-[active=true]:bg-sidebar-primary data-[active=true]:font-medium data-[active=true]:text-sidebar-primary-foreground [&>svg]:size-[18px]"
                >
                    <Link :href="item.href" @pointerenter="drawIcon">
                        <component :is="item.icon" />
                        <span>{{ item.title }}</span>
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
