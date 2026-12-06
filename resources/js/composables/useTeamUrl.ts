import { usePage } from '@inertiajs/vue3';

/** Builds URLs inside the current workspace: teamUrl('/calling/agents') => /acme/calling/agents */
export function useTeamUrl() {
    const page = usePage();

    const teamUrl = (path: string): string => {
        const slug = page.props.currentTeam?.slug ?? '';

        return `/${slug}${path.startsWith('/') ? path : `/${path}`}`;
    };

    return { teamUrl };
}
