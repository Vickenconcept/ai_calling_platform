<?php

namespace App\Http\Controllers\Mobile;

use App\Calling\Mobile\CallCards;
use App\Calling\Mobile\Format;
use App\Calling\Mobile\MobileError;
use App\Calling\Mobile\Recordings;
use App\Http\Controllers\Controller;
use App\Models\Call;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CallController extends Controller
{
    public function __construct(private readonly CallCards $cards, private readonly Recordings $recordings) {}

    public function index(Request $request): JsonResponse
    {
        $filter = $request->query('filter');
        $search = Format::search($request);
        $calls = $this->cards->ready()
            ->when($filter === 'attention', fn ($q) => $q->waitingForPerson())
            ->when($filter === 'in', fn ($q) => $q->where('direction', 'inbound'))
            ->when($filter === 'out', fn ($q) => $q->where('direction', 'outbound'))
            ->when($search !== '', fn ($q) => $this->cards->search($q, $search))
            ->orderByDesc('id')->cursorPaginate(Format::limit($request));

        return response()->json(Format::page($calls, $this->cards->card(...)) + ['attentionCount' => Call::query()->waitingForPerson()->count()]);
    }

    public function show(string $call): JsonResponse
    {
        return response()->json($this->cards->full($this->cards->ready()->findOrFail($call)));
    }

    public function update(Request $request, string $call): JsonResponse
    {
        $handled = (bool) $request->validate(['handled' => ['required', 'boolean']])['handled'];
        $found = $this->cards->ready()->findOrFail($call);
        $found->forceFill($handled ? ['handled_at' => $found->handled_at ?? now(), 'handled_by' => $found->handled_by ?? $request->user()->id] : ['handled_at' => null, 'handled_by' => null])->save();

        return response()->json($this->cards->card($found));
    }

    public function recording(string $call): JsonResponse
    {
        $found = $this->cards->finished()->findOrFail($call);
        abort_unless(filled($found->recording_url), 404);

        return response()->json($this->recordings->link($found));
    }

    /** Opened by the player with the signed link, which is the permission. */
    public function play(Request $request, string $recording): StreamedResponse
    {
        abort_unless($request->hasValidSignature(), 404);
        $call = Call::withoutGlobalScopes()->whereNotNull('recording_url')->findOrFail($recording);

        return $this->recordings->play($call, $request);
    }

    /** Answering inside the app needs a phone line that can ring it. Until there is one, the app is told so plainly. */
    public function notYet(): never
    {
        throw MobileError::unavailable('Answering calls in the app isn\'t ready yet. The AI answers for now.');
    }
}
