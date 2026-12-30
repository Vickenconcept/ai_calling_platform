<?php

namespace App\Http\Controllers\Mobile;

use App\Calling\Enums\ConsentStatus;
use App\Calling\Mobile\ContactCards;
use App\Calling\Mobile\Format;
use App\Calling\Mobile\MobileError;
use App\Calling\Support\PhoneRegions;
use App\Http\Controllers\Controller;
use App\Models\Call;
use App\Models\CallingSetting;
use App\Models\ConsentEvent;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\Suppression;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ContactController extends Controller
{
    public function __construct(private readonly ContactCards $cards) {}

    public function lists(): JsonResponse
    {
        return response()->json(['items' => ContactList::query()->withCount(['contacts' => fn ($q) => $q->callable()])->orderBy('id')->get()->map($this->list(...))->all()]);
    }

    public function index(Request $request): JsonResponse
    {
        $search = Format::search($request);
        $digits = Format::digits($search);
        $listId = (int) $request->query('listId');
        $matching = Contact::query()
            ->when($request->query('blocked') === 'true', fn ($q) => $q->blocked())
            ->when($listId, fn ($q) => $q->callable()->whereHas('lists', fn ($l) => $l->whereKey($listId)))
            ->when($search !== '', fn ($q) => $q->where(fn ($any) => $any->where('name', 'like', Format::like($search))
                ->when($digits, fn ($w) => $w->orWhere('phone_e164', 'like', "%{$digits}%"))));
        $page = (clone $matching)->orderByDesc('id')->cursorPaginate(Format::limit($request));

        return response()->json([
            'items' => $this->cards->cards($request->attributes->get('team')->id, $page->items()),
            'nextCursor' => $page->nextCursor()?->encode(),
            'total' => $matching->count(),
        ]);
    }

    public function phones(): JsonResponse
    {
        $blocked = Suppression::query()->pluck('phone_e164')->merge(Contact::query()->blocked()->pluck('phone_e164'))->unique()->values();

        return response()->json(['added' => Contact::query()->callable()->orderBy('id')->pluck('phone_e164')->all(), 'blocked' => $blocked->all()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'contacts' => ['required', 'array', 'min:1', 'max:500'],
            'contacts.*.name' => ['nullable', 'string', 'max:191'],
            'contacts.*.phone' => ['required', 'string', 'max:40'],
            'listId' => ['nullable', 'integer'],
            'newListName' => ['nullable', 'required_without:listId', 'string', 'max:120'],
            'source' => ['required', Rule::in(['manual', 'phone_import'])],
            'consentConfirmed' => ['required', 'accepted'],
        ], ['consentConfirmed.accepted' => 'Confirm that they agreed to be called.', 'newListName.required_without' => 'Choose a list.']);
        $teamId = $request->attributes->get('team')->id;
        $country = CallingSetting::forTeam($teamId)->country;
        $list = isset($data['listId']) ? ContactList::query()->find($data['listId']) : null;
        if (isset($data['listId']) && ! $list) {
            throw ValidationException::withMessages(['listId' => 'That list is not there any more.']);
        }

        $single = $data['source'] === 'manual' && count($data['contacts']) === 1;
        [$people, $skipped] = [[], []];
        foreach ($data['contacts'] as $person) {
            $phone = PhoneRegions::normalize($person['phone'], $country);
            if ($phone && ! isset($people[$phone])) {
                $people[$phone] = trim((string) ($person['name'] ?? '')) ?: null;
            } else {
                $skipped[] = ['phone' => $phone ?? $person['phone'], 'reason' => $phone ? 'already_added' : 'invalid_phone'];
            }
        }
        if ($single && ! $people) {
            throw ValidationException::withMessages(['phone' => 'Enter a full phone number.']);
        }

        $phones = array_map('strval', array_keys($people));
        $known = Contact::query()->whereIn('phone_e164', $phones)->get()->keyBy('phone_e164');
        $blocked = Suppression::query()->whereIn('phone_e164', $phones)->pluck('phone_e164')->merge(Contact::query()->blocked()->whereIn('phone_e164', $phones)->pluck('phone_e164'))->flip();
        if ($single && ($already = $known->first())) {
            throw new MobileError(409, 'phone_exists', 'That number is already in your contacts.', [
                'contactId' => (string) $already->id, 'name' => $already->name ?: $already->phone_e164, 'blocked' => $blocked->has($already->phone_e164),
            ]);
        }
        foreach ($phones as $phone) {
            if ($blocked->has($phone) || $known->has($phone)) {
                $skipped[] = ['phone' => $phone, 'reason' => $blocked->has($phone) ? 'on_do_not_call' : 'already_added'];
                unset($people[$phone]);
            }
        }

        $added = $people ? DB::transaction(function () use ($people, $teamId, $data, $request, &$list) {
            $list ??= ContactList::query()->firstOrCreate(['name' => trim($data['newListName'])]);

            return $this->add($teamId, $people, $data['source'] === 'manual' ? 'mobile' : 'phone_import', $list, $request->user());
        }) : [];

        return response()->json([
            'added' => $this->cards->cards($teamId, $added),
            'skipped' => $skipped,
            'list' => $list ? $this->list($list->loadCount(['contacts' => fn ($q) => $q->callable()])) : null,
        ], 201);
    }

    public function update(Request $request, string $contact): JsonResponse
    {
        $data = $request->validate(['listId' => ['sometimes', 'required', 'integer'], 'name' => ['sometimes', 'required', 'string', 'max:191']]);
        $found = Contact::query()->with('lists:contact_lists.id')->findOrFail($contact);
        if (isset($data['listId'])) {
            $list = ContactList::query()->find($data['listId']) ?? throw ValidationException::withMessages(['listId' => 'That list is not there any more.']);
            // Moved out of the list the app shows. Any others they are in, made on the website, stay.
            DB::transaction(function () use ($found, $list) {
                $found->lists()->detach($found->lists->min('id'));
                $list->attachContacts([$found->id]);
            });
        }
        if (isset($data['name'])) {
            $found->update(['name' => trim($data['name'])]);
        }

        return response()->json($this->cards->card($found));
    }

    /** Their calls and appointments stay, and so does a blocked number: it may never be called because someone tidied up. */
    public function destroy(string $contact): Response
    {
        $found = Contact::query()->findOrFail($contact);
        if (Call::query()->active()->where('contact_id', $found->id)->exists()) {
            throw MobileError::state('They are on a call right now. Try again when it ends.');
        }
        DB::transaction(function () use ($found) {
            if ($found->do_not_call || $found->consent_status === ConsentStatus::Revoked->value) {
                Suppression::query()->firstOrCreate(['phone_e164' => $found->phone_e164], ['reason' => 'opted_out', 'source' => 'mobile']);
            }
            $found->delete();
        });

        return response()->noContent();
    }

    public function block(Request $request, string $contact): JsonResponse
    {
        $reason = $request->validate(['reason' => ['required', Rule::in(['asked_to_stop', 'team'])]])['reason'];
        $found = Contact::query()->findOrFail($contact);
        $found->addToDoNotCall('mobile', $reason);

        return response()->json($this->cards->card($found));
    }

    public function allow(Request $request, string $contact): JsonResponse
    {
        $request->validate(['consentConfirmed' => ['required', 'accepted']], ['consentConfirmed.accepted' => 'Confirm that they agreed to be called again.']);
        $found = Contact::query()->findOrFail($contact);
        $found->allowCalls('mobile', $this->confirmedBy($request->user()));
        if (! $found->lists()->exists()) {
            (ContactList::query()->orderBy('id')->first() ?? ContactList::unsorted($found->team_id))->attachContacts([$found->id]);
        }

        return response()->json($this->cards->card($found));
    }

    /**
     * @param  array<string, string|null>  $people  name by number, none of them known yet
     * @return list<Contact>
     */
    private function add(int $teamId, array $people, string $source, ContactList $list, User $by): array
    {
        $now = now();
        $consent = ['consent_status' => ConsentStatus::Granted->value, 'consent_source' => $source, 'consent_evidence' => $this->confirmedBy($by), 'consent_at' => $now];
        $phones = array_map('strval', array_keys($people));
        Contact::query()->insertOrIgnore(array_map(fn (string $phone) => $consent + [
            'team_id' => $teamId, 'phone_e164' => $phone, 'name' => $people[$phone], 'country' => PhoneRegions::country($phone),
            'source' => $source, 'created_at' => $now, 'updated_at' => $now,
        ], $phones));
        $added = Contact::query()->whereIn('phone_e164', $phones)->orderBy('id')->get();
        ConsentEvent::query()->insert($added->map(fn (Contact $c) => [
            'team_id' => $teamId, 'contact_id' => $c->id, 'status' => ConsentStatus::Granted->value, 'source' => $source,
            'evidence' => $consent['consent_evidence'], 'recorded_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ])->all());
        $list->attachContacts($added->modelKeys());

        return $added->all();
    }

    private function confirmedBy(User $user): string
    {
        return "Confirmed in the phone app by {$user->name} ({$user->email})";
    }

    /** @return array<string, mixed> */
    private function list(ContactList $list): array
    {
        return ['id' => (string) $list->id, 'name' => $list->name, 'contacts' => (int) $list->contacts_count];
    }
}
