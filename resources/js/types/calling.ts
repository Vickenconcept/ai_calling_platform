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
    knowledge: string[] | null;
    qualification_questions: string[] | null;
    restrictions: string | null;
    transfer_number: string | null;
    personality: string;
    speaking_speed: string;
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
    monthly_cost_cents: number;
    rent_paid_until: string | null;
    rent_overdue_since: string | null;
    last_error: string | null;
    inbound_agent_id: number | null;
};

export type Contact = {
    id: number;
    name: string | null;
    phone_e164: string;
    company: string | null;
    country: string | null;
    consent_status: string;
    do_not_call: boolean;
    lists?: { id: number; name: string }[];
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
    direction?: 'inbound' | 'outbound';
    callback_of_call_id?: number | null;
    urgent?: boolean;
    handled_at?: string | null;
    created_at: string;
    started_at?: string | null;
    contact?: { name: string | null } | null;
    campaign?: { name: string } | null;
    agent?: { name: string } | null;
};

export type AgentTemplate = {
    tagline: string | null;
    label: string;
    use_case: string;
    objective: string;
    opening_line: string;
    questions: string[];
    facts: string[];
    restrictions: string;
};

export type Industry = { key: string; label: string; goals: string[] };

export type AgentFields = {
    name: string;
    business_name: string;
    use_case: string;
    objective: string;
    voice_profile_id: string;
    opening_line: string;
    transfer_number: string;
    /** One fact per line. */
    facts: string;
    questions: string[];
    restrictions: string;
    personality: string;
    speaking_speed: string;
};
