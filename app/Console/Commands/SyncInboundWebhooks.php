<?php

namespace App\Console\Commands;

use App\Calling\Numbers\NumberProvisioner;
use App\Models\PhoneNumber;
use Illuminate\Console\Command;

class SyncInboundWebhooks extends Command
{
    protected $signature = 'calling:sync-inbound';

    protected $description = 'Tell the voice service where to ask who should answer each incoming call, for every connected number. Run it after the public web address changes.';

    public function handle(NumberProvisioner $numbers): int
    {
        if (blank(config('calling.webhook_base_url'))) {
            $this->error('Set CALLING_WEBHOOK_BASE_URL first: the voice service needs a public address to ask.');

            return self::FAILURE;
        }

        $connected = PhoneNumber::withoutGlobalScopes()->where('status', 'active')->whereNotNull('voice_provider')->get();
        foreach ($connected as $number) {
            $numbers->syncInboundWebhook($number);
            $this->line("{$number->e164} ({$number->voice_provider})");
        }
        $this->info($connected->count().' number(s) updated.');

        return self::SUCCESS;
    }
}
