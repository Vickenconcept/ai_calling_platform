<?php

namespace App\Calling\Campaigns;

use App\Calling\Enums\ConsentStatus;
use App\Calling\Support\PhoneRegions;
use App\Models\CallingSetting;
use App\Models\ConsentEvent;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\Suppression;
use Illuminate\Support\Facades\DB;

/**
 * CSV import. Columns (header row required): phone, name, email, company, country,
 * timezone, language, consent (yes/no/blank), consent_source. Files saved by Excel and Google Sheets are
 * understood, with commas, semicolons or tabs. Numbers are normalised to E.164 (local formats are read using the
 * workspace country); rows on the do-not-call list are imported but stay blocked.
 */
class ContactImporter
{
    /** Rows saved together: enough to be quick, few enough to stay light. */
    private const CHUNK = 500;

    /** Other names people give the columns. */
    private const COLUMNS = [
        'phone' => ['phone number', 'phonenumber', 'phone no', 'mobile', 'mobile number', 'mobile phone', 'telephone', 'tel', 'number', 'cell', 'whatsapp', 'phone 1 - value'],
        'name' => ['full name', 'fullname', 'contact name', 'customer', 'customer name', 'contact'],
        'email' => ['email address', 'e-mail', 'mail'],
        'company' => ['company name', 'business', 'business name', 'organisation', 'organization'],
        'timezone' => ['time zone'],
        'language' => ['preferred language'],
    ];

    /** @return array{created: int, updated: int, invalid: int, suppressed: int, errors: list<string>} */
    public function import(int $teamId, string $csv, string $source = 'csv', ?string $defaultCountry = null, ?int $listId = null): array
    {
        // Local numbers are read as the workspace's country; international (+...) numbers work from anywhere.
        $defaultCountry ??= CallingSetting::forTeam($teamId)->country;
        $result = ['created' => 0, 'updated' => 0, 'invalid' => 0, 'suppressed' => 0, 'errors' => []];
        $rows = $this->rows($csv);
        $header = $this->header(array_shift($rows) ?? []);

        if (! in_array('phone', $header, true)) {
            $result['errors'][] = 'The CSV needs a "phone" column.';

            return $result;
        }

        $max = (int) config('calling.limits.csv_max_rows');
        if (count($rows) > $max) {
            $result['errors'][] = 'Only the first '.number_format($max).' of '.number_format(count($rows)).' rows were read. Put the rest in another file.';
        }

        $people = [];
        foreach (array_slice($rows, 0, $max) as $i => $row) {
            if (count(array_filter($row, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            $r = array_combine($header, array_pad(array_slice($row, 0, count($header)), count($header), ''));
            $phone = PhoneRegions::normalize($r['phone'], $defaultCountry);
            if (! $phone) {
                $result['invalid']++;
                $result['errors'][] = 'Row '.($i + 2).': invalid phone "'.$r['phone'].'"'.match (true) {
                    preg_match('/^\d(\.\d+)?E\+\d+$/i', trim((string) $r['phone'])) === 1 => ' (the spreadsheet shortened it: format the column as text and save again)',
                    $defaultCountry === null => ' (use +country code, or set your workspace country)',
                    default => '',
                };

                continue;
            }
            // Someone listed twice is one person: what the later row says is added to the first.
            $people[$phone] = array_merge($people[$phone] ?? [], array_filter($r, fn ($v) => trim((string) $v) !== ''));
        }

        $list = $listId ? ContactList::withoutGlobalScopes()->where('team_id', $teamId)->find($listId) : null;
        foreach (array_chunk($people, self::CHUNK, true) as $chunk) {
            // A chunk is saved whole or not at all, with everyone in it already in their list.
            DB::transaction(function () use ($teamId, $chunk, $source, &$list, &$result) {
                $ids = $this->save($teamId, $chunk, $source, $result);
                // With no list chosen they wait in "Unsorted": a contact never stands alone.
                ($list ??= ContactList::unsorted($teamId))->attachContacts($ids);
            });
        }

        return $result;
    }

    /**
     * @param  array<string, array<string, string>>  $people  by phone number
     * @param  array<string, mixed>  $result
     * @return list<int> the contacts' ids
     */
    private function save(int $teamId, array $people, string $source, array &$result): array
    {
        $phones = array_map('strval', array_keys($people));
        $known = Contact::withoutGlobalScopes()->where('team_id', $teamId)->whereIn('phone_e164', $phones)->get()->keyBy('phone_e164');
        $new = $events = $blocked = [];

        foreach ($people as $phone => $r) {
            $phone = (string) $phone;
            $existing = $known->get($phone);
            $text = fn (string $key, int $max) => mb_substr(trim((string) ($r[$key] ?? '')), 0, $max) ?: null;
            $status = match (true) {
                in_array(strtolower((string) $text('consent', 20)), ['yes', 'y', 'true', '1', 'granted'], true) => ConsentStatus::Granted,
                in_array(strtolower(trim((string) ($r['consent'] ?? ''))), ['no', 'n', 'false', '0', 'revoked'], true) => ConsentStatus::Revoked,
                default => ConsentStatus::Unknown,
            };
            $country = strtoupper((string) $text('country', 60));
            $data = array_filter([
                'name' => $text('name', 191), 'email' => $text('email', 191), 'company' => $text('company', 191),
                // Anything but a two-letter code is worked out from the number.
                'country' => strlen($country) === 2 ? $country : PhoneRegions::country($phone),
                'timezone' => $text('timezone', 64), 'preferred_language' => $text('language', 20), 'source' => $source,
            ], fn ($v) => $v !== null);

            // A revoked consent in the file always applies; a "granted" never overrides an existing revocation.
            $applyConsent = $status !== ConsentStatus::Unknown && ! ($existing?->consent_status === ConsentStatus::Revoked->value && $status === ConsentStatus::Granted);
            if ($applyConsent) {
                $data += ['consent_status' => $status->value, 'consent_source' => $text('consent_source', 120) ?? $source, 'consent_at' => now()];
                $events[$phone] = ['status' => $status->value, 'source' => $data['consent_source']];
                if ($status === ConsentStatus::Revoked) {
                    $data['do_not_call'] = true;
                    $blocked[] = $phone;
                }
            }

            if ($existing) {
                $existing->update($data);
                $result['updated']++;
            } else {
                $new[] = $data + [
                    'team_id' => $teamId, 'phone_e164' => $phone, 'name' => null, 'email' => null, 'company' => null, 'country' => null, 'timezone' => null,
                    'preferred_language' => null, 'consent_status' => ConsentStatus::Unknown->value, 'consent_source' => null, 'consent_at' => null,
                    'do_not_call' => false, 'created_at' => now(), 'updated_at' => now(),
                ];
                $result['created']++;
            }
        }

        // Every row names the same columns in the same order, as one statement needs.
        Contact::withoutGlobalScopes()->insertOrIgnore(array_map(function (array $row) {
            ksort($row);

            return $row;
        }, $new));
        $ids = Contact::withoutGlobalScopes()->where('team_id', $teamId)->whereIn('phone_e164', $phones)->pluck('id', 'phone_e164')->all();
        $stamp = ['team_id' => $teamId, 'created_at' => now(), 'updated_at' => now()];
        ConsentEvent::withoutGlobalScopes()->insert(array_map(
            fn (string $phone, array $event) => $event + $stamp + ['contact_id' => $ids[$phone], 'recorded_at' => now()],
            array_map('strval', array_keys($events)), array_values($events),
        ));
        Suppression::withoutGlobalScopes()->insertOrIgnore(array_map(fn (string $phone) => $stamp + ['phone_e164' => $phone, 'reason' => 'revoked_in_import', 'source' => $source], $blocked));
        $result['suppressed'] += Suppression::withoutGlobalScopes()->where('team_id', $teamId)->whereIn('phone_e164', $phones)->count();

        return array_values($ids);
    }

    /** @return list<list<string|null>> */
    private function rows(string $csv): array
    {
        // Excel marks the start of a file, and older versions do not save as UTF-8.
        $csv = (string) preg_replace('/^\xEF\xBB\xBF/', '', $csv);
        if (! mb_check_encoding($csv, 'UTF-8')) {
            $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1252');
        }
        $csv = trim(str_replace(["\r\n", "\r"], "\n", $csv));
        if ($csv === '') {
            return [];
        }

        $first = strtok($csv, "\n") ?: '';
        $counts = [',' => substr_count($first, ','), ';' => substr_count($first, ';'), "\t" => substr_count($first, "\t")];
        arsort($counts);

        // Read as a file, so a line break inside a quoted cell does not split the row.
        $file = fopen('php://temp', 'r+');
        fwrite($file, $csv);
        rewind($file);
        $rows = [];
        while (($row = fgetcsv($file, null, (string) array_key_first($counts), '"', '')) !== false) {
            $rows[] = $row;
        }
        fclose($file);

        return $rows;
    }

    /**
     * @param  list<string|null>  $cells
     * @return list<string>
     */
    private function header(array $cells): array
    {
        $names = array_map(fn ($cell) => strtolower(trim((string) $cell)), $cells);
        foreach (self::COLUMNS as $column => $others) {
            if (in_array($column, $names, true)) {
                continue;
            }
            foreach ($names as $i => $name) {
                if (in_array(str_replace('_', ' ', $name), $others, true)) {
                    $names[$i] = $column;
                    break;
                }
            }
        }

        return $names;
    }
}
