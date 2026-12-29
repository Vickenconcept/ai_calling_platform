/** The face and colour of each ready-made agent. Portraits live in public/images/agents. */
export type Persona = {
    tagline: string;
    /** No portrait: shown with an icon instead. */
    blank?: boolean;
};

const personas: Record<string, Persona> = {
    receptionist: {
        tagline: 'Answers calls and takes messages',
    },
    lead_qualifier: {
        tagline: 'Finds out who is really interested',
    },
    appointment_setter: {
        tagline: 'Agrees a day and time',
    },
    reminder: {
        tagline: 'Reminds people before they forget',
    },
    payment_reminder: {
        tagline: 'Follows up on money due, politely',
    },
    survey: {
        tagline: 'Collects short, honest feedback',
    },
    custom: {
        tagline: 'Write it your own way',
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
