<?php

namespace App\Http\Controllers\Calling;

use App\Calling\Contracts\VerifiesIdentity;
use App\Calling\Data\AvailableNumber;
use App\Calling\Enums\ProviderKind;
use App\Calling\Exceptions\NumberSetupException;
use App\Calling\Exceptions\ProviderException;
use App\Calling\Exceptions\ProviderNotConfigured;
use App\Calling\Exceptions\UnsupportedOperation;
use App\Calling\Numbers\CallingNumbers;
use App\Calling\Numbers\CarrierList;
use App\Calling\Numbers\NumberOrders;
use App\Calling\Numbers\NumberProvisioner;
use App\Calling\Numbers\NumberRouting;
use App\Calling\Numbers\OwnNumberAccess;
use App\Calling\Registry\ProviderRegistry;
use App\Calling\Support\CustomerMessage;
use App\Enums\TeamRole;
use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\CallingSetting;
use App\Models\NumberOrder;
use App\Models\PhoneNumber;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PhoneNumberController extends Controller
{
    public function index(Request $request, ProviderRegistry $registry, NumberRouting $routing): Response
    {
        $teamId = $request->attributes->get('team')->id;
        $admin = $request->user()->isPlatformAdmin();
        $team = $request->attributes->get('team');

        return Inertia::render('calling/PhoneNumbers', [
            'numbers' => PhoneNumber::query()->latest()->get(),
            // Only whether the platform's numbers are in use: a workspace never sees which numbers they are.
            'usesPlatformNumbers' => app(CallingNumbers::class)->shared($teamId)->isNotEmpty(),
            'canGetOwn' => OwnNumberAccess::allowed($team, $request->user()),
            // The country of a number the team was asked to set up and has not added yet.
            'setupRequested' => $team->own_numbers_requested_at && isset($team->own_number_request['setup']) ? $team->own_number_request['country'] : null,
            'requestedOwn' => $team->own_numbers_requested_at !== null,
            'agents' => Agent::query()->where('status', 'published')->orderBy('name')->get(['id', 'name']),
            'carriers' => app(CarrierList::class)->for($teamId, $admin),
            'routing' => $routing->map(),
            'testNumber' => CallingSetting::forTeam($teamId)->test_number,
            'orders' => $this->canManage($request)
                ? NumberOrder::query()->whereNot('status', NumberOrder::READY)->latest('id')->limit(10)->get()
                : [],
            'canManage' => $this->canManage($request),
        ]);
    }

    public function search(Request $request, ProviderRegistry $registry, NumberProvisioner $numbers)
    {
        $this->authorizeOwnNumbers($request);
        $data = $this->validateOrder($request, $registry);
        $teamId = $request->attributes->get('team')->id;

        return $this->attempt(function () use ($registry, $numbers, $data, $teamId) {
            // Checked first, so a provider is never even asked about a country it does not serve.
            $numbers->assertOffered($data['telephony_provider'], $data['country']);
            $carrier = $registry->telephonyFor($teamId, $data['telephony_provider']);
            // Countries that ask for documents sell no number until they are checked.
            $documents = $carrier instanceof VerifiesIdentity ? $carrier->typesNeedingDocuments($data['country']) : [];
            $found = $documents ? [] : $numbers->search($teamId, $carrier->key(), $data['country']);

            return back()->with('number_search', [
                'provider' => $carrier->key(),
                'country' => $data['country'],
                'offers' => array_map(fn (AvailableNumber $n) => (array) $n, $found),
                'document_types' => $documents,
            ]);
        });
    }

    /** Spends money at the carrier, so it only runs with an explicit confirm flag. */
    public function purchase(Request $request, ProviderRegistry $registry, NumberProvisioner $numbers)
    {
        abort_unless($this->canManage($request), 403);
        $this->authorizeOwnNumbers($request);
        $data = $request->validate([
            'e164' => ['required', 'string', 'max:32'],
            'telephony_provider' => ['required', 'string', Rule::in($registry->keys(ProviderKind::Telephony))],
            'confirm_purchase' => ['accepted'],
            'share' => ['sometimes', 'boolean'],
        ]);

        return $this->attempt(function () use ($request, $numbers, $data) {
            $number = $numbers->purchase($request->attributes->get('team')->id, $data['telephony_provider'], $data['e164']);
            if ($request->boolean('share') && $request->user()->isPlatformAdmin()) {
                $number->update(['shared' => true]);
            }

            return back()->with('success', $number->status === 'active' ? 'Your new number is ready.' : 'Number ordered. We are connecting it.');
        });
    }

    /** Sends the customer to the carrier's identity check. */
    public function verify(Request $request, ProviderRegistry $registry, NumberOrders $orders)
    {
        abort_unless($this->canManage($request), 403);
        $this->authorizeOwnNumbers($request);
        $data = $this->validateOrder($request, $registry) + $request->validate(['number_type' => ['required', 'in:local,national,mobile']]);
        $team = $request->attributes->get('team');

        return $this->attempt(fn () => Inertia::location($orders->start(
            $team->id, $data['telephony_provider'], $data['country'], $data['number_type'],
            route('calling.numbers.index', ['current_team' => $team->slug]),
        )->verification_url));
    }

    public function connect(Request $request, PhoneNumber $number, NumberProvisioner $numbers)
    {
        abort_unless($this->canManage($request), 403);
        if ($number->status !== 'active') {
            $number->update(['status' => $number->provider_number_id || $number->source === 'byo' ? 'connecting' : 'ordering', 'last_error' => null]);
            $numbers->queueConnect($number);
        }

        return back();
    }

    public function answering(Request $request, PhoneNumber $number, NumberProvisioner $numbers)
    {
        abort_unless($this->canManage($request), 403);
        $data = $request->validate(['agent_id' => ['nullable', 'integer']]);
        // Tenant scoped: another workspace's agent is not found.
        $agent = ($data['agent_id'] ?? null) ? Agent::query()->findOrFail($data['agent_id']) : null;

        return $this->attempt(function () use ($numbers, $number, $agent) {
            $numbers->setAnswering($number, $agent);

            return back()->with('success', $agent ? "{$agent->name} now answers {$number->e164}." : 'Incoming calls are no longer answered.');
        });
    }

    public function destroy(Request $request, PhoneNumber $number, NumberProvisioner $numbers)
    {
        abort_unless($this->canManage($request), 403);

        return $this->attempt(function () use ($number, $numbers) {
            $numbers->remove($number);

            return back()->with('success', 'Number removed.');
        });
    }

    /** Asks the platform admin to switch on private numbers for this workspace. */
    public function requestOwn(Request $request)
    {
        abort_unless($this->canManage($request), 403);
        $details = $request->validate([
            'country' => ['required', 'string', 'size:2'],
            'business' => ['required', 'string', 'max:191'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        OwnNumberAccess::request($request->attributes->get('team'), $details);

        return back()->with('success', 'Request sent. We will switch it on for you.');
    }

    /** A number in a country where none can be bought online is set up by the team, so it is asked for. */
    public function requestSetup(Request $request)
    {
        abort_unless($this->canManage($request), 403);
        $this->authorizeOwnNumbers($request);
        $details = $request->validate([
            'country' => ['required', 'string', 'size:2'],
            'business' => ['required', 'string', 'max:191'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        OwnNumberAccess::requestSetup($request->attributes->get('team'), ['setup' => '1'] + $details);

        return back()->with('success', 'Request sent. We will set the number up, and it will appear on this page.');
    }

    private function authorizeOwnNumbers(Request $request): void
    {
        abort_unless(OwnNumberAccess::allowed($request->attributes->get('team'), $request->user()), 403, 'Private numbers are not switched on for this workspace.');
    }

    /** @return array{country: string, telephony_provider: string} */
    private function validateOrder(Request $request, ProviderRegistry $registry): array
    {
        $data = $request->validate([
            'country' => ['required', 'string', 'size:2'],
            'telephony_provider' => ['required', 'string', Rule::in($registry->keys(ProviderKind::Telephony))],
        ]);

        return ['country' => strtoupper($data['country'])] + $data;
    }

    /** A failing provider produces a message about that provider only; the rest of the page keeps working. */
    private function attempt(Closure $action): mixed
    {
        try {
            return $action();
        } catch (NumberSetupException $e) {
            return back()->with('error', $e->getMessage());
        } catch (UnsupportedOperation|ProviderNotConfigured $e) {
            report($e); // The customer is only told it is unavailable; the admin is told why.

            return back()->with('error', CustomerMessage::for(request()->user(), $e));
        } catch (ProviderException $e) {
            report($e);

            return back()->with('error', CustomerMessage::UNAVAILABLE);
        }
    }

    private function canManage(Request $request): bool
    {
        return (bool) $request->user()->teamRole($request->attributes->get('team'))?->isAtLeast(TeamRole::Admin);
    }
}
