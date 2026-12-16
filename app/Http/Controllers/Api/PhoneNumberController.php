<?php

namespace App\Http\Controllers\Api;

use App\Calling\Contracts\TelephonyProvider;
use App\Calling\Contracts\VerifiesIdentity;
use App\Calling\Data\AvailableNumber;
use App\Calling\Exceptions\NumberSetupException;
use App\Calling\Exceptions\ProviderException;
use App\Calling\Exceptions\ProviderNotConfigured;
use App\Calling\Exceptions\UnsupportedOperation;
use App\Calling\Numbers\CallingNumbers;
use App\Calling\Numbers\NumberOrders;
use App\Calling\Numbers\NumberProvisioner;
use App\Calling\Numbers\NumberRouting;
use App\Calling\Numbers\OwnNumberAccess;
use App\Calling\Registry\ProviderRegistry;
use App\Calling\Support\CustomerMessage;
use App\Enums\TeamRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\PhoneNumberResource;
use App\Models\Agent;
use App\Models\PhoneNumber;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

class PhoneNumberController extends Controller
{
    public function __construct(
        private readonly NumberProvisioner $numbers,
        private readonly NumberRouting $routing,
        private readonly ProviderRegistry $registry,
    ) {}

    /** The workspace's own numbers, plus what it calls from without one. */
    public function index(Request $request, CallingNumbers $calling): AnonymousResourceCollection
    {
        $team = $request->attributes->get('team');

        return PhoneNumberResource::collection(PhoneNumber::query()->latest()->paginate(50))->additional([
            'shared_numbers' => $calling->shared($team->id)->pluck('e164'),
            'can_get_own_number' => OwnNumberAccess::allowed($team, $request->user()),
            'own_number_requested' => $team->own_numbers_requested_at !== null,
        ]);
    }

    public function requestOwn(Request $request): JsonResponse
    {
        $this->authorizeManage($request);
        OwnNumberAccess::request($request->attributes->get('team'));

        return response()->json(status: 202);
    }

    /** The app asks by country only; which service supplies it stays on the server. */
    public function search(Request $request): JsonResponse
    {
        $this->authorizeOwnNumbers($request);
        $country = $this->country($request);
        $teamId = $this->teamId($request);

        return $this->attempt(function () use ($request, $country, $teamId) {
            $carrier = $this->carrier($request, $country);
            $documents = $carrier instanceof VerifiesIdentity ? $carrier->typesNeedingDocuments($country) : [];
            $offers = $documents ? [] : $this->numbers->search($teamId, $carrier->key(), $country);

            return response()->json([
                'offers' => array_map(fn (AvailableNumber $offer) => [
                    'e164' => $offer->e164, 'country' => $offer->country, 'type' => $offer->type,
                    'monthly_cost_cents' => $offer->monthlyCostCents, 'setup_cost_cents' => $offer->setupCostCents,
                ], $offers),
                'document_types' => $documents,
            ]);
        });
    }

    /** Spends money, so it only runs with an explicit confirm flag. */
    public function purchase(Request $request): JsonResponse
    {
        $this->authorizeManage($request);
        $this->authorizeOwnNumbers($request);
        $country = $this->country($request);
        $data = $request->validate(['e164' => ['required', 'string', 'max:32'], 'confirm_purchase' => ['accepted']]);

        return $this->attempt(function () use ($request, $country, $data) {
            $number = $this->numbers->purchase($this->teamId($request), $this->carrier($request, $country)->key(), $data['e164']);

            return (new PhoneNumberResource($number))->response()->setStatusCode(201);
        });
    }

    /** Returns the identity check page the app should open. */
    public function verify(Request $request, NumberOrders $orders): JsonResponse
    {
        $this->authorizeManage($request);
        $this->authorizeOwnNumbers($request);
        $country = $this->country($request);
        $data = $request->validate(['number_type' => ['required', 'in:local,national,mobile']]);
        $team = $request->attributes->get('team');

        return $this->attempt(fn () => response()->json(['url' => $orders->start(
            $team->id, $this->carrier($request, $country)->key(), $country, $data['number_type'],
            route('calling.numbers.index', ['current_team' => $team->slug]),
        )->verification_url]));
    }

    public function connect(Request $request, PhoneNumber $number): PhoneNumberResource
    {
        $this->authorizeManage($request);
        if ($number->status !== 'active') {
            $number->update(['status' => $number->provider_number_id || $number->source === 'byo' ? 'connecting' : 'ordering', 'last_error' => null]);
            $this->numbers->queueConnect($number);
        }

        return new PhoneNumberResource($number->refresh());
    }

    public function answering(Request $request, PhoneNumber $number): JsonResponse
    {
        $this->authorizeManage($request);
        $data = $request->validate(['agent_id' => ['nullable', 'integer']]);
        $agent = ($data['agent_id'] ?? null) ? Agent::query()->findOrFail($data['agent_id']) : null;

        return $this->attempt(function () use ($number, $agent) {
            $this->numbers->setAnswering($number, $agent);

            return (new PhoneNumberResource($number->refresh()))->response();
        });
    }

    public function destroy(Request $request, PhoneNumber $number): JsonResponse
    {
        $this->authorizeManage($request);

        return $this->attempt(function () use ($number) {
            $this->numbers->remove($number);

            return response()->json(status: 204);
        });
    }

    private function authorizeOwnNumbers(Request $request): void
    {
        abort_unless(OwnNumberAccess::allowed($request->attributes->get('team'), $request->user()), 403, 'Private numbers are not switched on for this workspace.');
    }

    private function country(Request $request): string
    {
        return strtoupper($request->validate(['country' => ['required', 'string', 'size:2']])['country']);
    }

    private function carrier(Request $request, string $country): TelephonyProvider
    {
        $key = $this->routing->carriersFor($country)[0]
            ?? throw new NumberSetupException('Numbers are not available for this country yet.');

        return $this->registry->telephonyFor($this->teamId($request), $key);
    }

    private function attempt(Closure $action): JsonResponse
    {
        try {
            return $action();
        } catch (NumberSetupException $e) {
            $message = $e->getMessage();
        } catch (UnsupportedOperation|ProviderNotConfigured $e) {
            $message = CustomerMessage::for(request()->user(), $e);
        } catch (ProviderException $e) {
            report($e);
            $message = CustomerMessage::UNAVAILABLE;
        }

        throw ValidationException::withMessages(['number' => $message]);
    }

    private function authorizeManage(Request $request): void
    {
        abort_unless((bool) $request->user()->teamRole($request->attributes->get('team'))?->isAtLeast(TeamRole::Admin), 403);
    }

    private function teamId(Request $request): int
    {
        return $request->attributes->get('team')->id;
    }
}
