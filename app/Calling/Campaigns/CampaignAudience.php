<?php

namespace App\Calling\Campaigns;

use App\Calling\Enums\ConsentStatus;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Contact;
use App\Models\ContactList;

/**
 * Works out who a campaign would call from the lists and people chosen for it. People who must never be
 * called (do-not-call, opted out) are counted as skipped and never added. Everything is read through the
 * tenant scope, so ids from another workspace simply match nobody.
 */
class CampaignAudience
{
    /**
     * @param  list<int>  $listIds
     * @param  list<int>  $contactIds
     * @param  bool  $skipOtherCampaigns  leaves out anyone in another campaign that is not finished
     * @return array{ids: list<int>, total: int, skipped: int, elsewhere: int}
     */
    public function resolve(array $listIds = [], array $contactIds = [], bool $everyone = false, bool $skipOtherCampaigns = false): array
    {
        $people = Contact::query()->select(['id', 'do_not_call', 'consent_status'])
            ->where(function ($query) use ($listIds, $contactIds, $everyone) {
                if ($everyone) {
                    return $query;
                }
                $query->whereIn('id', $contactIds)
                    ->orWhereIn('id', fn ($sub) => $sub->select('contact_id')->from('contact_contact_list')
                        ->whereIn('contact_list_id', ContactList::query()->whereIn('id', $listIds)->select('id')));
            })->get();

        $callable = $people->reject(fn (Contact $c): bool => $c->do_not_call || $c->consent_status === ConsentStatus::Revoked->value);

        $skipped = $people->count() - $callable->count();
        $elsewhere = 0;
        if ($skipOtherCampaigns) {
            $taken = CampaignContact::query()->whereIn('campaign_id', Campaign::query()->where('status', '!=', 'completed')->select('id'))
                ->distinct()->pluck('contact_id')->flip();
            $free = $callable->reject(fn (Contact $c): bool => $taken->has($c->id));
            $elsewhere = $callable->count() - $free->count();
            $callable = $free;
        }

        return ['ids' => $callable->pluck('id')->values()->all(), 'total' => $people->count(), 'skipped' => $skipped, 'elsewhere' => $elsewhere];
    }
}
