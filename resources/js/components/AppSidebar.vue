<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    CalendarDays,
    Bot,
    LayoutGrid,
    Megaphone,
    PhoneCall,
    Settings2,
    ShieldCheck,
    Sparkles,
    UserCog,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import TeamSwitcher from '@/components/TeamSwitcher.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCallingNav } from '@/composables/useCallingNav';
import { dashboard } from '@/routes';
import type { NavItem } from '@/types';

const page = usePage();

const dashboardUrl = computed(() =>
    page.props.currentTeam ? dashboard(page.props.currentTeam.slug).url : '/',
);

const { base, path, isActive } = useCallingNav();
const c = computed(() => `${base.value}/calling`);

const homeItems = computed<NavItem[]>(() => [
    {
        title: 'Dashboard',
        href: dashboardUrl.value,
        icon: LayoutGrid,
        isActive: isActive('/dashboard'),
    },
    {
        title: 'Command Center',
        href: `${c.value}/insights`,
        icon: Sparkles,
        isActive: isActive('/calling/insights'),
    },
    {
        title: 'Appointments',
        href: `${c.value}/appointments`,
        icon: CalendarDays,
        isActive: isActive('/calling/appointments'),
    },
]);
const callingItems = computed<NavItem[]>(() => [
    {
        title: 'AI Agents',
        href: `${c.value}/agents`,
        icon: Bot,
        isActive: isActive('/calling/agents'),
    },
    {
        title: 'Campaigns',
        href: `${c.value}/campaigns`,
        icon: Megaphone,
        isActive: isActive('/calling/campaigns'),
    },
    {
        title: 'Contacts',
        href: `${c.value}/contacts`,
        icon: Users,
        isActive: isActive('/calling/contacts'),
    },
    {
        title: 'Calls',
        href: `${c.value}/live`,
        icon: PhoneCall,
        isActive: isActive('/calling/live', '/calling/calls'),
    },
]);
const workspaceItems = computed<NavItem[]>(() => [
    {
        title: 'Setup & billing',
        href: `${c.value}/integrations`,
        icon: Settings2,
        isActive: isActive(
            '/calling/numbers',
            '/calling/integrations',
            '/calling/billing',
        ),
    },
]);
const adminItems = computed<NavItem[]>(() => [
    {
        title: 'Customers',
        href: '/admin/users',
        icon: UserCog,
        isActive: isActive('/admin/users'),
    },
    {
        title: 'Platform',
        href: '/admin/numbers',
        icon: ShieldCheck,
        // The whole segment: a workspace address can begin with "admin" too.
        isActive:
            /^\/admin(\/|$)/.test(path.value) &&
            !path.value.startsWith('/admin/users'),
    },
]);
</script>

<template>
    <Sidebar collapsible="icon" variant="sidebar">
        <SidebarHeader class="pt-[calc(0.5rem+env(safe-area-inset-top))]">
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboardUrl">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
            <SidebarMenu>
                <SidebarMenuItem>
                    <TeamSwitcher />
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent class="[scrollbar-width:none]">
            <NavMain label="Home" :items="homeItems" />
            <NavMain label="Calling" :items="callingItems" />
            <NavMain label="Workspace" :items="workspaceItems" />
            <NavMain
                v-if="page.props.auth.isAdmin"
                label="Administration"
                :items="adminItems"
            />
        </SidebarContent>

        <SidebarFooter class="pb-[calc(0.5rem+env(safe-area-inset-bottom))]">
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
