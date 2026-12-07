export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
};

export type Agent = {
    id: number;
    name: string;
    business_name: string;
    use_case: string;
    voice_profile_id: string | null;
    status: string;
    version: number;
    opening_line: string | null;
    objective: string | null;
};

export type VoiceProfile = {
    id: string;
    label: string;
    region: string;
    language: string;
    languages: string[];
    support: 'native' | 'approximate' | 'unverified' | 'unsupported';
};

export type PhoneNumber = {
    id: number;
    e164: string;
    label: string | null;
    country: string | null;
    telephony_provider: string;
    status: string;
    source: string;
};

export type Contact = {
    id: number;
    name: string | null;
    phone_e164: string;
    company: string | null;
    country: string | null;
    consent_status: string;
    do_not_call: boolean;
};

export type CallRow = {
    id: number;
    to_number: string;
    from_number?: string;
    status: string;
    outcome: string | null;
    duration_seconds: number | null;
    summary: string | null;
    is_test: boolean;
    created_at: string;
    started_at?: string | null;
    contact?: { name: string | null } | null;
    campaign?: { name: string } | null;
    agent?: { name: string } | null;
};
