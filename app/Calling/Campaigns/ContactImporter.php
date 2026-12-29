<?php

namespace App\Calling\Campaigns;

use App\Calling\Enums\ConsentStatus;
use App\Calling\Support\PhoneRegions;
use App\Models\CallingSetting;
use App\Models\ConsentEvent;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\Suppression;

/**
 * CSV import. Columns (header row required): phone, name, email, company, country,
 * timezone, language, consent (yes/no/blank), consent_source. Numbers are normalised
 * to E.164 (local formats are read using the workspace country); rows on the do-not-call list
 * are imported but stay blocked.
 */
class ContactImporter
{
    /** @return array{created: int, updated: int, invalid: int, suppressed: int, errors: list<string>} */
    public function import(int $teamId, string $csv, string $source = 'csv', ?string $defaultCountry = null, ?int $listId = null): array
    {
        // Local numbers are read as the workspace's country; international (+...) numbers work from anywhere.
        $defaultCountry ??= CallingSetting::forTeam($teamId)->country;
        $result = ['created' => 0, 'updated' => 0, 'invalid' => 0, 'suppressed' => 0, 'errors' => []];
        $rows = array_map('str_getcsv', preg_split('/\r\n|\n|\r/', trim($csv)) ?: []);
        $header = array_map(fn ($h) => strtolower(trim((string) $h)), array_shift($rows) ?? []);

        if (! in_array('phone', $header, true)) {
            $result['errors'][] = 'The CSV needs a "phone" column.';

            return $result;
        }

        $inList = [];
        $max = (int) config('calling.limits.csv_max_rows');
        foreach (array_slice($rows, 0, $max) as $i => $row) {
            if (count(array_filter($row, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            $r = array_combine($header, array_pad(array_slice($row, 0, count($header)), count($header), ''));
            $phone = PhoneRegions::normalize($r['phone'] ?? null, $defaultCountry);
            if (! $phone) {
                $result['invalid']++;
                $result['errors'][] = 'Row '.($i + 2).': invalid phone "'.($r['phone'] ?? '').'"'.($defaultCountry ? '' : ' (use +country code, or set your workspace country)');

                continue;
            }

            $consent = strtolower(trim($r['consent'] ?? ''));
            $status = match (true) {
                in_array($consent, ['yes', 'y', 'true', '1', 'granted'], true) => ConsentStatus::Granted,
                in_array($consent, ['no', 'n', 'false', '0', 'revoked'], true) => ConsentStatus::Revoked,
                default => ConsentStatus::Unknown,
            };

            $existing = Contact::withoutGlobalScopes()->where('team_id', $teamId)->where('phone_e164', $phone)->first();
            $data = array_filter([
                'name' => trim($r['name'] ?? '') ?: null,
                'email' => trim($r['email'] ?? '') ?: null,
                'company' => trim($r['company'] ?? '') ?: null,
                'country' => strtoupper(trim($r['country'] ?? '')) ?: PhoneRegions::country($phone),
                'timezone' => trim($r['timezone'] ?? '') ?: null,
                'preferred_language' => trim($r['language'] ?? '') ?: null,
                'source' => $source,
            ], fn ($v) => $v !== null);

            // A revoked consent in the file always applies; a "granted" never overrides an existing revocation.
            $applyConsent = $status !== ConsentStatus::Unknown && ! ($existing?->consent_status === ConsentStatus::Revoked->value && $status === ConsentStatus::Granted);
            if ($applyConsent) {
                $data += ['consent_status' => $status->value, 'consent_source' => trim($r['consent_source'] ?? '') ?: $source, 'consent_at' => now()];
                if ($status === ConsentStatus::Revoked) {
                    $data['do_not_call'] = true;
                }
            }

            $contact = Contact::withoutGlobalScopes()->updateOrCreate(['team_id' => $teamId, 'phone_e164' => $phone], $data);
            $contact->wasRecentlyCreated ? $result['created']++ : $result['updated']++;
            $inList[] = $contact->id;

            if ($applyConsent) {
                ConsentEvent::withoutGlobalScopes()->create(['team_id' => $teamId, 'contact_id' => $contact->id, 'status' => $status->value, 'source' => $data['consent_source'], 'recorded_at' => now()]);
            }
            if ($status === ConsentStatus::Revoked) {
                Suppression::withoutGlobalScopes()->firstOrCreate(['team_id' => $teamId, 'phone_e164' => $phone], ['reason' => 'revoked_in_import', 'source' => $source]);
            }
            if (Suppression::withoutGlobalScopes()->where('team_id', $teamId)->where('phone_e164', $phone)->exists()) {
                $result['suppressed']++;
            }
        }

        // Everyone in the file goes into the chosen list, new and existing contacts alike. With none chosen they
        // wait in "Unsorted": a contact never stands alone.
        if ($inList) {
            $list = $listId ? ContactList::withoutGlobalScopes()->where('team_id', $teamId)->find($listId) : null;
            ($list ?? ContactList::unsorted($teamId))->attachContacts($inList);
        }

        return $result;
    }
}
