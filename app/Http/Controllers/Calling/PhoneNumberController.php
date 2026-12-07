<?php

namespace App\Http\Controllers\Calling;

use App\Calling\Data\AvailableNumber;
use App\Calling\Data\NumberSearchCriteria;
use App\Calling\Enums\ProviderKind;
use App\Calling\Exceptions\ProviderException;
use App\Calling\Exceptions\ProviderNotConfigured;
use App\Calling\Exceptions\UnsupportedOperation;
use App\Calling\Registry\ProviderRegistry;
use App\Calling\Support\PhoneRegions;
use App\Http\Controllers\Controller;
use App\Models\CallingSetting;
use App\Models\PhoneNumber;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PhoneNumberController extends Controller
{
    public function index(ProviderRegistry $registry): Response
    {
        return Inertia::render('calling/PhoneNumbers', [
            'numbers' => PhoneNumber::query()->latest()->get(),
            'carriers' => array_map(function (string $key) use ($registry) {
                $p = $registry->telephony($key);

                return ['key' => $key, 'label' => $p->label(), 'capabilities' => $p->capabilities()];
            }, $registry->keys(ProviderKind::Telephony)),
        ]);
    }

    /** Adds a number the tenant already owns (bring your own carrier). No money is spent. */
    public function store(Request $request, ProviderRegistry $registry)
    {
        $data = $request->validate([
            'e164' => ['required', 'string', 'max:32'],
            'label' => ['nullable', 'string', 'max:120'],
            'telephony_provider' => ['required', 'string'],
        ]);
        $e164 = PhoneRegions::normalize($data['e164'], CallingSetting::forTeam($request->attributes->get('team')->id)->country);
        if (! $e164 || ! $registry->has(ProviderKind::Telephony, $data['telephony_provider'])) {
            return back()->with('error', 'Enter the number in international format, for example +14155550123.');
        }

        PhoneNumber::updateOrCreate(['e164' => $e164], [
            'label' => $data['label'] ?? null, 'country' => PhoneRegions::country($e164),
            'telephony_provider' => $data['telephony_provider'], 'source' => 'byo', 'status' => 'active',
        ]);

        return back()->with('success', 'Number added.');
    }

    public function search(Request $request, ProviderRegistry $registry)
    {
        $data = $request->validate(['country' => ['required', 'string', 'size:2'], 'telephony_provider' => ['nullable', 'string']]);

        try {
            $provider = $registry->telephonyFor($request->attributes->get('team')->id, $data['telephony_provider'] ?? null);
            $found = $provider->searchNumbers(new NumberSearchCriteria(strtoupper($data['country'])));
        } catch (UnsupportedOperation|ProviderNotConfigured|ProviderException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('numbers_found', array_map(fn (AvailableNumber $n) => (array) $n, $found));
    }

    /** Spends money at the carrier, so it only runs with an explicit confirm flag. */
    public function purchase(Request $request, ProviderRegistry $registry)
    {
        $data = $request->validate([
            'e164' => ['required', 'string'], 'country' => ['required', 'string', 'size:2'],
            'monthly_cost_cents' => ['required', 'integer', 'min:0'], 'telephony_provider' => ['nullable', 'string'],
            'confirm_purchase' => ['accepted'],
        ]);

        try {
            $provider = $registry->telephonyFor($request->attributes->get('team')->id, $data['telephony_provider'] ?? null);
            $bought = $provider->buyNumber(new AvailableNumber($data['e164'], strtoupper($data['country']), monthlyCostCents: $data['monthly_cost_cents']));
        } catch (UnsupportedOperation|ProviderNotConfigured|ProviderException $e) {
            return back()->with('error', $e->getMessage());
        }

        PhoneNumber::create([
            'e164' => $bought->e164, 'country' => $bought->country, 'telephony_provider' => $provider->key(),
            'provider_number_id' => $bought->providerNumberId, 'source' => 'managed', 'monthly_cost_cents' => $bought->monthlyCostCents, 'status' => 'active',
        ]);

        return back()->with('success', 'Number purchased.');
    }

    public function destroy(PhoneNumber $number)
    {
        $number->delete();

        return back();
    }
}
