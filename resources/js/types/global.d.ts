import type { Directive } from 'vue';
import type { Auth } from '@/types/auth';
import type { Team } from '@/types/teams';

// Extend ImportMeta interface for Vite...
declare module 'vite/client' {
    interface ImportMetaEnv {
        readonly VITE_APP_NAME: string;
        [key: string]: string | boolean | undefined;
    }

    interface ImportMeta {
        readonly env: ImportMetaEnv;
        readonly glob: <T>(pattern: string) => Record<string, () => Promise<T>>;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            credit: {
                cents: number;
                minutes: number;
                trial_days: number | null;
                trial_ended: boolean;
                trial_used: string | null;
                needs_plan: boolean;
                state: 'platform' | 'trial' | 'good' | 'low' | 'empty';
            } | null;
            /** Unread lines behind the bell. */
            alerts: number;
            impersonating: boolean;
            sidebarOpen: boolean;
            currentTeam: Team | null;
            teams: Team[];
            region: {
                country: string | null;
                countries: {
                    code: string;
                    name: string;
                    dial: string;
                    tz: string;
                }[];
            } | null;
            flash: {
                success?: string | null;
                error?: string | null;
                number_search?: unknown;
                api_key?: string | null;
                import_errors?: string[] | null;
            };
            [key: string]: unknown;
        };
    }
}

declare module 'vue' {
    interface GlobalDirectives {
        vFocus: Directive<HTMLElement, boolean | undefined>;
    }

    interface ComponentCustomProperties {
        $inertia: typeof Router;
        $page: Page;
        $headManager: ReturnType<typeof createHeadManager>;
    }
}
