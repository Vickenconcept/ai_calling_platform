/** The face and colour of each ready-made agent. Portraits live in public/images/agents. */
export type Persona = {
    tagline: string;
    glow: string;
    /** No portrait: shown with an icon instead. */
    blank?: boolean;
};

const personas: Record<string, Persona> = {
    receptionist: {
        tagline: 'Answers calls and takes messages',
        glow: 'from-blue-500/30 via-sky-400/15',
    },
    lead_qualifier: {
        tagline: 'Finds out who is really interested',
        glow: 'from-violet-500/30 via-fuchsia-400/15',
    },
    appointment_setter: {
        tagline: 'Agrees a day and time',
        glow: 'from-emerald-500/30 via-teal-400/15',
    },
    reminder: {
        tagline: 'Reminds people before they forget',
        glow: 'from-amber-500/30 via-orange-400/15',
    },
    payment_reminder: {
        tagline: 'Follows up on money due, politely',
        glow: 'from-rose-500/30 via-pink-400/15',
    },
    survey: {
        tagline: 'Collects short, honest feedback',
        glow: 'from-cyan-500/30 via-sky-400/15',
    },
    custom: {
        tagline: 'Write it your own way',
        glow: 'from-slate-500/25 via-slate-400/10',
        blank: true,
    },
};

export const persona = (key?: string | null): Persona =>
    personas[key ?? ''] ?? personas.custom;

// Countries whose workspaces are shown Black agents.
const african = new Set([
    'NG',
    'GH',
    'KE',
    'TZ',
    'UG',
    'RW',
    'ZA',
    'ET',
    'SN',
    'CI',
    'CM',
]);

export const avatar = (key?: string | null, country?: string | null): string =>
    `/images/agents/${african.has(country ?? '') ? 'african/' : ''}${key}.webp`;
