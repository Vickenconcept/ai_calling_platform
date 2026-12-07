import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

export type Tab = { label: string; href: string; match: string };

/** One definition of the product's sections, shared by the sidebar and the in-page tab bars. */
export function useCallingNav() {
    const page = usePage();
    const base = computed(() => `/${page.props.currentTeam?.slug ?? ''}`);
    const path = computed(() => page.url.split('?')[0]);

    const callTabs = computed<Tab[]>(() => [
        {
            label: 'Live now',
            href: `${base.value}/calling/live`,
            match: '/calling/live',
        },
        {
            label: 'History',
            href: `${base.value}/calling/calls`,
            match: '/calling/calls',
        },
    ]);
    const setupTabs = computed<Tab[]>(() => [
        {
            label: 'Phone numbers',
            href: `${base.value}/calling/numbers`,
            match: '/calling/numbers',
        },
        {
            label: 'Integrations',
            href: `${base.value}/calling/integrations`,
            match: '/calling/integrations',
        },
        {
            label: 'Billing & usage',
            href: `${base.value}/calling/billing`,
            match: '/calling/billing',
        },
    ]);

    const isActive = (...matches: string[]) =>
        matches.some((m) => path.value.includes(m));

    return { base, callTabs, setupTabs, isActive };
}
