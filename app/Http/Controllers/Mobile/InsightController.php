<?php

namespace App\Http\Controllers\Mobile;

use App\Calling\Billing\Trial;
use App\Calling\Mobile\Figures;
use App\Calling\Mobile\Format;
use App\Calling\Mobile\PhoneAssistant;
use App\Calling\Mobile\Spending;
use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use App\Models\CallingSetting;
use App\Models\UsageEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The Home screen, figures, billing, the assistant and the notification list. */
class InsightController extends Controller
{
    public function dashboard(Request $request, Figures $figures): JsonResponse
    {
        return response()->json($figures->home($request->attributes->get('team')->id, $request->user()));
    }

    public function analytics(Request $request, Figures $figures): JsonResponse
    {
        $period = $request->validate(['period' => ['nullable', Rule::in(['month', 'last-month', 'week'])]])['period'] ?? 'month';

        return response()->json($figures->period($request->attributes->get('team')->id, $period));
    }

    public function billing(Request $request, Spending $spending): JsonResponse
    {
        $team = $request->attributes->get('team');
        $month = now()->setTimezone(CallingSetting::forTeam($team->id)->localTimezone())->startOfMonth();
        // One line for each price a minute was charged at, so minutes times rate is always the cost shown.
        $usage = [];
        $entries = UsageEntry::query()->leftJoin('calls', 'calls.id', '=', 'usage_entries.call_id')
            ->whereIn('usage_entries.type', ['call_minutes', Trial::USAGE])->where('usage_entries.created_at', '>=', $month->utc())->orderBy('usage_entries.id')
            ->toBase()->get(['usage_entries.type', 'usage_entries.quantity', 'usage_entries.amount_cents', 'calls.direction']);
        foreach ($entries as $entry) {
            $minutes = (int) $entry->quantity;
            if ($minutes < 1) {
                continue;
            }
            $rate = intdiv(-(int) $entry->amount_cents, $minutes);
            [$kind, $label] = match (true) {
                $entry->type === Trial::USAGE => ['automated', 'Free trial calls'],
                $entry->direction === 'inbound' => ['callback', 'Call-backs answered'],
                default => ['automated', 'Outgoing calls'],
            };
            $line = &$usage["{$label}|{$rate}"];
            $line ??= ['kind' => $kind, 'label' => $label, 'minutes' => 0, 'rate' => $rate];
            $line['minutes'] += $minutes;
            unset($line);
        }
        $usage = array_values($usage);

        return response()->json([
            'credit' => Format::money($spending->balance($team->id)),
            'creditIsLow' => $spending->isLow($team->id),
            'estimatedCallsLeft' => $spending->callsLeft($team->id),
            'topUpUrl' => route('calling.billing.index', ['current_team' => $team->slug]),
            'month' => $month->format('Y-m'),
            'total' => Format::money(array_sum(array_map(fn (array $line) => $line['minutes'] * $line['rate'], $usage))),
            'usage' => array_map(fn (array $line) => ['rate' => Format::money($line['rate']), 'cost' => Format::money($line['minutes'] * $line['rate'])] + $line, $usage),
            'trial' => $spending->trial($team->id),
        ]);
    }

    public function ask(Request $request, PhoneAssistant $assistant): JsonResponse
    {
        $data = $request->validate(['conversationId' => ['nullable', 'string', 'max:60'], 'text' => ['required', 'string', 'max:300']]);

        return response()->json($assistant->answer($request->attributes->get('team')->id, $request->user(), trim($data['text'])));
    }

    public function notifications(Request $request): JsonResponse
    {
        $mine = AppNotification::query()->where('user_id', $request->user()->id);

        return response()->json(Format::page((clone $mine)->orderByDesc('id')->cursorPaginate(Format::limit($request)), fn (AppNotification $n) => [
            'id' => (string) $n->id,
            'type' => $n->type,
            'title' => $n->title,
            'body' => $n->body,
            'createdAt' => Format::moment($n->created_at),
            'read' => $n->read_at !== null,
            'callId' => $n->call_id ? (string) $n->call_id : null,
            'campaignId' => $n->campaign_id ? (string) $n->campaign_id : null,
        ]) + ['unreadCount' => $mine->whereNull('read_at')->count()]);
    }

    public function read(Request $request): JsonResponse
    {
        $data = $request->validate(['all' => ['sometimes', 'boolean'], 'ids' => ['required_without:all', 'array', 'max:200'], 'ids.*' => ['integer']]);
        $unread = AppNotification::query()->where('user_id', $request->user()->id)->whereNull('read_at');
        (clone $unread)->when(! ($data['all'] ?? false), fn ($q) => $q->whereKey($data['ids'] ?? []))->update(['read_at' => now()]);

        return response()->json(['unreadCount' => $unread->count()]);
    }
}
