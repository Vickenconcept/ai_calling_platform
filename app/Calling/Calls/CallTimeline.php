<?php

namespace App\Calling\Calls;

use App\Calling\Data\ParsedEvent;
use App\Calling\Enums\CallEventType;
use App\Calling\Enums\CallStatus;
use App\Calling\Support\FailureLog;
use App\Models\Call;
use App\Models\CallStep;
use Carbon\CarbonInterface;
use Throwable;

/**
 * The record of when each thing happened to a call. The first time a step is seen is the one that stays, and
 * a record that cannot be written never stops the call itself.
 */
class CallTimeline
{
    /** In the order they happen. */
    private const STEPS = [
        'queued' => 'Added to the queue',
        'dialed' => 'Dialed',
        'stopped' => 'Taken back before dialing',
        'connected' => 'Call connected',
        'ended' => 'Call ended',
        'heard' => 'We learned it had ended',
        'result' => 'Result saved',
    ];

    public static function created(Call $call): void
    {
        if ($call->direction !== 'inbound') {
            self::mark($call, 'queued');
        }
    }

    public static function updated(Call $call): void
    {
        if ($call->wasChanged('status') && $call->status === CallStatus::Dialing->value) {
            self::mark($call, 'dialed');
        }
        if ($call->wasChanged('status') && $call->status === CallStatus::Cancelled->value) {
            self::mark($call, 'stopped');
        }
        if ($call->wasChanged('outcome') && $call->outcome !== null) {
            self::mark($call, 'result');
        }
    }

    /** What the voice service told us, with its own times where it gives them. */
    public static function heard(Call $call, ParsedEvent $event): void
    {
        $state = $event->state;
        if ($event->type === CallEventType::Started) {
            self::mark($call, 'connected', $state?->startedAt);

            return;
        }
        if (! $state || ! in_array($event->type, [CallEventType::Ended, CallEventType::Analyzed, CallEventType::Failed], true)) {
            return;
        }
        if ($state->startedAt && $state->durationSeconds) {
            self::mark($call, 'connected', $state->startedAt);
        }
        if ($state->endedAt) {
            self::mark($call, 'ended', $state->endedAt);
        }
        self::mark($call, 'heard', null, str_starts_with($event->eventKey, 'poll:') || str_starts_with($event->eventKey, 'recovered:') ? 'asked' : 'report');
    }

    /** @return list<array{step: string, label: string, at: string, note: string|null}> */
    public static function for(Call $call, bool $admin): array
    {
        $steps = CallStep::query()->where('call_id', $call->id)->get()->keyBy('step');
        $inbound = $call->direction === 'inbound';
        // Calls made before the record was kept still have these.
        $known = [
            'queued' => $inbound ? null : $call->created_at,
            'dialed' => $inbound ? null : $call->started_at,
            'connected' => $inbound ? $call->started_at : null,
            'result' => $call->outcome !== null ? $call->ended_at : null,
        ];

        return collect(self::STEPS)->map(function (string $label, string $step) use ($steps, $known, $call, $admin) {
            $at = $steps->get($step)?->happened_at ?? $known[$step] ?? null;
            // A test call is watched live, so asking about it is normal.
            $asked = $step === 'heard' && $admin && ! $call->is_test && $steps->get($step)?->source === 'asked';

            return $at ? [
                'step' => $step, 'label' => $label, 'at' => $at->toIso8601String(),
                'note' => $asked ? 'No report had arrived by itself, so the app asked for it. If every call says this, check CALLING_WEBHOOK_BASE_URL, then open the agent and save it again.' : null,
            ] : null;
        })->filter()->values()->all();
    }

    private static function mark(Call $call, string $step, ?CarbonInterface $at = null, ?string $source = null): void
    {
        try {
            CallStep::query()->insertOrIgnore([
                'team_id' => $call->team_id, 'call_id' => $call->id, 'step' => $step, 'source' => $source,
                'happened_at' => ($at ?? now())->copy()->setTimezone(config('app.timezone'))->toDateTimeString(),
            ]);
        } catch (Throwable $e) {
            FailureLog::record($e, 'Recording call steps');
        }
    }
}
