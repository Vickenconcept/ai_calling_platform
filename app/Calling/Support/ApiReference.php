<?php

namespace App\Calling\Support;

/**
 * What the Developers page tells people about the API. Each entry names its route, and a test checks that the
 * route exists, so this cannot drift from what the app really serves.
 */
class ApiReference
{
    /**
     * @return list<array{title: string, endpoints: list<array{method: string, path: string, route: string, summary: string, fields: list<string>}>}>
     */
    public static function groups(): array
    {
        return [
            ['title' => 'Agents', 'endpoints' => [
                self::endpoint('GET', 'agents', 'api.agents.index', 'List your agents.'),
                self::endpoint('POST', 'agents', 'api.agents.store', 'Create an agent.', [
                    'name (required)', 'business_name (required)', 'use_case (required)', 'objective', 'opening_line',
                    'transfer_number (with + and country code)', 'knowledge (list of facts)', 'qualification_questions (list)',
                    'restrictions', 'personality: professional, friendly, consultative or energetic', 'speaking_speed: slow, normal or fast',
                ]),
                self::endpoint('GET', 'agents/{agent}', 'api.agents.show', 'One agent.'),
                self::endpoint('PUT', 'agents/{agent}', 'api.agents.update', 'Change an agent. Same fields as creating one.'),
                self::endpoint('POST', 'agents/{agent}/publish', 'api.agents.publish', 'Make the agent live, so it can take and place calls.'),
                self::endpoint('DELETE', 'agents/{agent}', 'api.agents.destroy', 'Remove an agent.'),
                self::endpoint('POST', 'agents/{agent}/test-call', 'api.agents.test-call', 'Ring your own test phone with the agent.', [
                    'phone_number_id (the line to call from)', 'contact_id (practise as this contact)',
                ]),
                self::endpoint('GET', 'test-calls/{call}', 'api.test-calls.show', 'Follow a test call until it has an outcome.'),
                self::endpoint('POST', 'test-calls/{call}/end', 'api.test-calls.end', 'Hang up a test call.'),
            ]],
            ['title' => 'Calls', 'endpoints' => [
                self::endpoint('GET', 'calls', 'api.calls.index', 'Call history, newest first, 25 to a page.'),
                self::endpoint('GET', 'calls/live', 'api.calls.live', 'Calls going on now.'),
                self::endpoint('GET', 'calls/{call}', 'api.calls.show', 'One call, with its summary and what was said.'),
            ]],
            ['title' => 'Contacts', 'endpoints' => [
                self::endpoint('GET', 'contacts', 'api.contacts.index', 'Your contacts, 25 to a page. Add ?q= to search by name or number.'),
                self::endpoint('POST', 'contacts', 'api.contacts.store', 'Add one contact. A number that already exists is updated.', [
                    'phone (required, with + and country code)', 'name', 'email', 'company', 'country', 'timezone', 'language', 'consent: true or false', 'consent_source',
                ]),
                self::endpoint('GET', 'contacts/{contact}', 'api.contacts.show', 'One contact.'),
                self::endpoint('PUT', 'contacts/{contact}', 'api.contacts.update', 'Change a contact\'s details.', ['name', 'email', 'company', 'timezone', 'preferred_language']),
                self::endpoint('POST', 'contacts/import', 'api.contacts.import', 'Upload a CSV file of contacts (multipart, field "file", up to 5 MB).'),
                self::endpoint('POST', 'contacts/{contact}/do-not-call', 'api.contacts.dnc', 'Never call this contact again.'),
                self::endpoint('POST', 'contacts/{contact}/consent', 'api.contacts.consent', 'Record that a contact agreed to, or withdrew from, being called.', [
                    'status: granted or revoked (required)', 'source', 'evidence',
                ]),
            ]],
            ['title' => 'Contact lists', 'endpoints' => [
                self::endpoint('GET', 'lists', 'api.lists.index', 'Your lists, with how many people are in each.'),
                self::endpoint('POST', 'lists', 'api.lists.store', 'Make a list, like "May leads".', ['name (required)']),
                self::endpoint('POST', 'lists/{list}/contacts', 'api.lists.contacts', 'Put contacts into a list.', ['contact_ids: list of contact ids']),
            ]],
            ['title' => 'Appointments', 'endpoints' => [
                self::endpoint('GET', 'appointments', 'api.appointments.index', 'Visits and meetings your agents arranged, soonest first.', [
                    'status: booked, done or cancelled', 'upcoming: true for those still to come', 'include_tests: true to show test calls too',
                ]),
                self::endpoint('GET', 'appointments/{appointment}', 'api.appointments.show', 'One appointment.'),
                self::endpoint('PUT', 'appointments/{appointment}', 'api.appointments.update', 'Mark it done or cancelled, or move it to another day.', [
                    'status: booked, done or cancelled', 'date: YYYY-MM-DD', 'time: HH:MM (leave out when only the day is agreed)',
                ]),
            ]],
            ['title' => 'Campaigns', 'endpoints' => [
                self::endpoint('GET', 'campaigns', 'api.campaigns.index', 'Your campaigns.'),
                self::endpoint('POST', 'campaigns', 'api.campaigns.store', 'Create a campaign. How fast it calls and how it retries is set by the platform for your account.', [
                    'name, agent_id, timezone (required)', 'calling_hours_start and calling_hours_end, like 09:00 and 17:00', 'calling_days: list of 1 (Monday) to 7',
                    'contact_list_ids: lists to call', 'contact_ids: people to call', 'phone_number_id', 'starts_at', 'all_contacts: true to add everyone', 'skip_other_campaigns: true to leave out people in another unfinished campaign',
                ]),
                self::endpoint('POST', 'campaigns/{campaign}/contacts', 'api.campaigns.contacts', 'Add contacts to a campaign.', ['contact_ids: list of contact ids']),
                self::endpoint('POST', 'campaigns/{campaign}/start', 'api.campaigns.start', 'Start calling.'),
                self::endpoint('POST', 'campaigns/{campaign}/pause', 'api.campaigns.pause', 'Pause calling.'),
            ]],
            ['title' => 'Phone numbers', 'endpoints' => [
                self::endpoint('GET', 'numbers', 'api.numbers.index', 'Your numbers.'),
                self::endpoint('POST', 'numbers/search', 'api.numbers.search', 'Find numbers you can buy.', ['country: two letters, like US (required)']),
                self::endpoint('POST', 'numbers/purchase', 'api.numbers.purchase', 'Buy a number from a search. This spends money.', ['e164 (required)', 'confirm_purchase: true (required)']),
                self::endpoint('PUT', 'numbers/{number}/answering', 'api.numbers.answering', 'Choose which agent answers calls to this number.', ['agent_id (or null for none)']),
            ]],
            ['title' => 'Workspace', 'endpoints' => [
                self::endpoint('GET', 'dashboard', 'api.dashboard', 'The numbers behind your dashboard.'),
                self::endpoint('GET', 'billing', 'api.billing', 'Your balance and usage.'),
                self::endpoint('GET', 'settings', 'api.settings.show', 'Calling settings.'),
                self::endpoint('PUT', 'settings', 'api.settings.update', 'Change calling settings.'),
            ]],
        ];
    }

    /**
     * @param  list<string>  $fields
     * @return array{method: string, path: string, route: string, summary: string, fields: list<string>}
     */
    private static function endpoint(string $method, string $path, string $route, string $summary, array $fields = []): array
    {
        return compact('method', 'path', 'route', 'summary', 'fields');
    }
}
