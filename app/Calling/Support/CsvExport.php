<?php

namespace App\Calling\Support;

use App\Calling\Tenancy\TenantContext;
use App\Models\CallingSetting;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Sends rows as a CSV file a little at a time, so a long list never fills the memory. */
class CsvExport
{
    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @param  list<string>  $headings
     * @param  Closure(mixed): list<string|int|null>  $row
     */
    public function download(int $teamId, string $name, array $headings, Builder|Relation $query, Closure $row): StreamedResponse
    {
        return response()->streamDownload(function () use ($teamId, $headings, $query, $row) {
            // The file is written after the request's own work is over, so the workspace is named again here.
            $this->tenant->run($teamId, function () use ($headings, $query, $row) {
                $file = fopen('php://output', 'w');
                // Tells Excel the names are UTF-8.
                fwrite($file, "\xEF\xBB\xBF");
                fputcsv($file, $headings, ',', '"', '');
                foreach ($query->lazyByIdDesc(500) as $record) {
                    fputcsv($file, array_map(self::safe(...), $row($record)), ',', '"', '');
                }
                fclose($file);
            });
        }, Str::slug($name).'-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** The clock of the person asking, so times match the page they see. Without it, the workspace's country. */
    public function timezone(Request $request, int $teamId): string
    {
        $asked = $request->query('tz');

        return is_string($asked) && in_array($asked, timezone_identifiers_list(\DateTimeZone::ALL_WITH_BC), true) ? $asked : CallingSetting::forTeam($teamId)->localTimezone();
    }

    /** Text that a spreadsheet would run as a formula is made plain. A phone number is left as it is. */
    private static function safe(string|int|null $value): string
    {
        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) && ! preg_match('/^\+\d+$/', $value) ? "'".$value : $value;
    }
}
