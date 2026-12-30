<?php

namespace App\Calling\Support;

use App\Calling\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Support\Str;
use Throwable;

/** What was going on when something failed: whose account, who was signed in, what they were doing, and on what. */
class FailureContext
{
    /** Pages and buttons in the words an administrator would use. Anything else is named after its address. */
    private const ACTIONS = [
        'calling.numbers.search' => 'Searching numbers to buy',
        'calling.numbers.purchase' => 'Buying a number',
        'calling.numbers.verify' => 'Starting an identity check',
        'calling.numbers.connect' => 'Connecting a number',
        'calling.numbers.destroy' => 'Removing a number',
        'calling.numbers.answering' => 'Choosing who answers a number',
        'calling.billing.pay' => 'Paying for credit',
        'calling.billing.plan.store' => 'Paying for a plan',
        'calling.billing.return' => 'Coming back from paying',
        'webhooks.payments' => 'Payment notice',
        'webhooks.receive' => 'Call report from a service',
        'webhooks.inbound' => 'Incoming call',
    ];

    private const JOBS = [
        'PlaceCallJob' => 'Placing a call',
        'ConnectNumberJob' => 'Connecting a number',
        'ProcessProviderEventJob' => 'Reading a call report',
        'DispatchDueCampaignsJob' => 'Running campaigns',
        'DispatchOutboxJob' => 'Billing finished calls',
        'AnalyseCallJob' => 'Reading a finished call',
        'MoveAgentsToVoiceJob' => 'Moving agents to another voice service',
        'SyncNumberOrdersJob' => 'Checking number orders',
        'RenewNumberRentalsJob' => 'Charging monthly number rent',
        'RenewPlansJob' => 'Renewing monthly plans',
        'ReconcilePaymentsJob' => 'Checking unfinished payments',
    ];

    private static ?Job $job = null;

    /** Remembers the background job being worked on; null when it is done. */
    public static function working(?Job $job): void
    {
        self::$job = $job;
    }

    /** @return array{team_id: ?int, user_id: ?int, action: string, subject: ?string} */
    public static function of(Throwable $e): array
    {
        $request = request();
        $route = $request->route();
        $user = rescue(fn () => auth()->user(), null, false);
        $teamId = TenantContext::teamOf($e) ?? app(TenantContext::class)->id()
            ?? $request->attributes->get('team')?->id ?? ($route ? $user?->current_team_id : null);

        if ($route) {
            $action = self::ACTIONS[$route->getName()] ?? Str::headline(str_replace(['.', 'calling'], [' ', ''], (string) ($route->getName() ?: $request->method().' '.$route->uri())));
            // An admin helping a customer is not the customer.
            if ($request->hasSession() && $request->session()->has('impersonator_id')) {
                $action .= ' (admin signed in as them)';
            }

            return ['team_id' => $teamId, 'user_id' => $user?->id, 'action' => Str::limit($action, 157), 'subject' => null];
        }

        if (self::$job) {
            $name = class_basename(self::$job->resolveName());

            return ['team_id' => $teamId, 'user_id' => null, 'action' => Str::limit(self::JOBS[$name] ?? Str::headline($name), 157), 'subject' => self::subject()];
        }

        return ['team_id' => $teamId, 'user_id' => null, 'action' => 'Background work', 'subject' => null];
    }

    /** What the job was about, from the id it carries: "Call 12", "Phone number 3". */
    private static function subject(): ?string
    {
        $command = rescue(fn () => unserialize((string) (self::$job->payload()['data']['command'] ?? '')), null, false);
        foreach (is_object($command) ? get_object_vars($command) : [] as $name => $value) {
            if (str_ends_with($name, 'Id') && is_int($value)) {
                return ucfirst(Str::lower(Str::headline(substr($name, 0, -2)))).' '.$value;
            }
        }

        return null;
    }
}
