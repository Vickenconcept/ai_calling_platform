<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    Bot,
    CreditCard,
    History,
    LayoutGrid,
    Megaphone,
    Phone,
    PhoneCall,
    Plug,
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
import { dashboard } from '@/routes';
import type { NavItem } from '@/types';

const page = usePage();

const dashboardUrl = computed(() =>
    page.props.currentTeam ? dashboard(page.props.currentTeam.slug).url : '/',
);

const base = computed(() => `/${page.props.currentTeam?.slug ?? ''}/calling`);

const mainNavItems = computed<NavItem[]>(() => [
    { title: 'Dashboard', href: dashboardUrl.value, icon: LayoutGrid },
    { title: 'AI Agents', href: `${base.value}/agents`, icon: Bot },
    { title: 'Phone Numbers', href: `${base.value}/numbers`, icon: Phone },
    { title: 'Contacts', href: `${base.value}/contacts`, icon: Users },
    { title: 'Campaigns', href: `${base.value}/campaigns`, icon: Megaphone },
    { title: 'Live Calls', href: `${base.value}/live`, icon: PhoneCall },
    { title: 'Call History', href: `${base.value}/calls`, icon: History },
    { title: 'Integrations', href: `${base.value}/integrations`, icon: Plug },
    { title: 'Billing & usage', href: `${base.value}/billing`, icon: CreditCard },
]);
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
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

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
