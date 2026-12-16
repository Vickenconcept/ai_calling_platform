<?php

namespace App\Jobs;

use App\Calling\Exceptions\ProviderException;
use App\Calling\Exceptions\ProviderNotConfigured;
use App\Calling\Exceptions\ProviderUnavailable;
use App\Calling\Exceptions\UnsupportedOperation;
use App\Calling\Numbers\NumberProvisioner;
use App\Calling\Tenancy\TenantContext;
use App\Models\PhoneNumber;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ConnectNumberJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    public int $uniqueFor = 900;

    public function __construct(public int $phoneNumberId)
    {
        $this->onQueue(config('calling.queues.telephony'));
    }

    public function uniqueId(): string
    {
        return (string) $this->phoneNumberId;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return (array) config('calling.job_backoff');
    }

    public function handle(NumberProvisioner $provisioner, TenantContext $tenant): void
    {
        $number = PhoneNumber::withoutGlobalScopes()->find($this->phoneNumberId);
        if (! $number) {
            return;
        }

        try {
            $tenant->run($number->team_id, fn () => $provisioner->connect($number));
        } catch (ProviderUnavailable $e) {
            // Circuit open: wait it out instead of burning attempts against a vendor that is down.
            $this->release($e->retryAfterSeconds);
        } catch (ProviderNotConfigured|UnsupportedOperation $e) {
            $this->fail($e);
        } catch (ProviderException $e) {
            if (! $e->retryable) {
                $this->fail($e);

                return;
            }
            throw $e;
        }
    }

    public function failed(Throwable $e): void
    {
        report($e);
        PhoneNumber::withoutGlobalScopes()->whereKey($this->phoneNumberId)->where('status', '!=', 'active')->update([
            'status' => 'error',
            'last_error' => 'We could not connect this number. Retry in a few minutes.',
        ]);
    }
}
