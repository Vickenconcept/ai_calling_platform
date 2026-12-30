import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

export type Tab = {
    label: string;
    href: string;
    match: string;
    /** Active only on this very page, for a tab whose path starts the others'. */
    exact?: boolean;
};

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
            label: 'Settings',
            href: `${base.value}/calling/integrations`,
            match: '/calling/integrations',
        },
        {
            label: 'Billing & usage',
            href: `${base.value}/calling/billing`,
            match: '/calling/billing',
        },
        {
            label: page.props.auth.ownNumbers
                ? 'Phone numbers'
                : 'Request a number',
            href: `${base.value}/calling/numbers`,
            match: '/calling/numbers',
        },
        {
            label: 'Developers',
            href: `${base.value}/calling/developers`,
            match: '/calling/developers',
        },
    ]);

    const adminTabs: Tab[] = [
        { label: 'Numbers', href: '/admin/numbers', match: '/admin/numbers' },
        { label: 'Plans', href: '/admin/plans', match: '/admin/plans' },
        { label: 'Prices', href: '/admin', match: '/admin', exact: true },
        {
            label: 'Services',
            href: '/admin/services',
            match: '/admin/services',
        },
        {
            label: 'Analysis',
            href: '/admin/analysis',
            match: '/admin/analysis',
        },
        { label: 'Calls', href: '/admin/calls', match: '/admin/calls' },
        { label: 'Errors', href: '/admin/errors', match: '/admin/errors' },
        { label: 'Guide', href: '/admin/guide', match: '/admin/guide' },
    ];

    const isActive = (...matches: string[]) =>
        matches.some((m) => path.value.includes(m));

    return { base, path, callTabs, setupTabs, adminTabs, isActive };
}
