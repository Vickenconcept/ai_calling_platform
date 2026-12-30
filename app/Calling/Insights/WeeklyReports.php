<?php

namespace App\Calling\Insights;

use App\Calling\Alerts\AppAlerts;
use App\Calling\Tenancy\TenantContext;
use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\Team;
use App\Models\WeeklyReport;
use App\Notifications\WeeklyReportReady;
use Throwable;

/** Writes each workspace's Monday report once, and emails it to the owner. */
class WeeklyReports
{
    /** The hour on Monday, in the workspace's own country, from which the report may go out. */
    private const HOUR = 8;

    public function __construct(
        private readonly InsightReport $report,
        private readonly IssueAdvice $advice,
        private readonly CallAnalysis $analysis,
        private readonly TenantContext $tenant,
    ) {}

    public function sendDue(): void
    {
        // Only workspaces that spoke to someone this week have anything to report.
        $teams = Call::withoutGlobalScopes()->where('is_test', false)->whereNotNull('analysed_at')
            ->where('created_at', '>=', now()->subDays(7))->distinct()->pluck('team_id');

        foreach ($teams as $teamId) {
            try {
                $this->tenant->run((int) $teamId, fn () => $this->send((int) $teamId));
            } catch (Throwable $e) {
                report($e); // one workspace's trouble must not hold back the others
            }
        }
    }

    private function send(int $teamId): void
    {
        $settings = CallingSetting::forTeam($teamId)->refresh();
        $local = now()->setTimezone((string) config("countries.{$settings->country}.tz", config('app.timezone')));
        $weekStart = $local->startOfWeek()->toDateString();

        if (! $settings->weekly_report_enabled || ! $local->isMonday() || $local->hour < self::HOUR
            || WeeklyReport::query()->whereDate('week_start', $weekStart)->exists()) {
            return;
        }

        $report = WeeklyReport::query()->create(['team_id' => $teamId, 'week_start' => $weekStart, 'data' => $this->write($teamId)]);

        Team::query()->find($teamId)?->owner()?->notify(new WeeklyReportReady($report));
        app(AppAlerts::class)->weekly($teamId);
    }

    /** @return array<string, mixed> */
    private function write(int $teamId): array
    {
        $full = $this->report->build($teamId, false);
        $issues = array_slice(array_values(array_filter($full['issues'], fn (array $i) => $i['week'] > 0 && ! ($i['status'] === 'fixed' && ! $i['since_marked']))), 0, 5);

        // The most pressing point comes with something to do about it.
        $top = $full['attention'][0] ?? null;
        if ($top && ! $top['advice'] && $this->analysis->switchedOn($teamId)) {
            try {
                $top['advice'] = $this->advice->for($teamId, $top['kind'], $top['topic'])?->advice;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return [
            'week' => $full['week'],
            'before' => $full['before'],
            'issues' => array_map(fn (array $i) => array_intersect_key($i, array_flip(['kind', 'topic', 'week', 'before'])), $issues),
            'fixed' => array_values(array_map(
                fn (array $i) => ['topic' => $i['topic'], 'since' => (int) $i['since_marked']],
                array_filter($full['issues'], fn (array $i) => $i['status'] === 'fixed'),
            )),
            'advice' => $top && $top['advice'] ? ['topic' => $top['topic'], 'actions' => $top['advice']] : null,
        ];
    }
}
