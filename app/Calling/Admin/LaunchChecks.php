<?php

namespace App\Calling\Admin;

use App\Calling\Enums\ProviderKind;
use App\Calling\Registry\ProviderRegistry;
use App\Jobs\DispatchDueCampaignsJob;
use App\Models\PhoneNumber;
use Illuminate\Support\Facades\Cache;

/** Looks at this server as it is now and says what still stands between it and real customers. Never shows a key. */
class LaunchChecks
{
    public function __construct(private readonly ProviderRegistry $registry) {}

    /** @return list<array{label: string, ok: bool, must: bool, help: string}> must: customers would be harmed without it */
    public function all(): array
    {
        $voiceKey = (string) config('calling.default_voice_provider');
        $carrierKey = (string) config('calling.numbers.main_carrier');
        $voice = $this->registry->has(ProviderKind::VoiceAgent, $voiceKey) ? $this->registry->voiceAgent($voiceKey) : null;
        $carrier = $this->registry->has(ProviderKind::Telephony, $carrierKey) ? $this->registry->telephony($carrierKey) : null;
        $lastRun = Cache::get(DispatchDueCampaignsJob::LAST_RUN);
        $webhooks = (string) config('calling.webhook_base_url');
        $paystack = (string) config('calling.payments.paystack.secret_key');
        $database = (string) config('database.connections.'.config('database.default').'.driver');
        $check = fn (string $label, bool $ok, string $help, bool $must = true) => ['label' => $label, 'ok' => $ok, 'must' => $must, 'help' => $help];

        $checks = [
            $check('Error details are hidden from visitors', ! config('app.debug') && app()->isProduction(), 'Set APP_ENV=production and APP_DEBUG=false.'),
            $check('The site address is secure', str_starts_with((string) config('app.url'), 'https://'), 'Set APP_URL to your https:// address.'),
            $check('A database made for many users', $database !== 'sqlite', 'Use MySQL or PostgreSQL. SQLite locks when several things write at once.'),
            $check('Emails are really sent', ! in_array(config('mail.default'), ['log', 'array'], true), 'Set MAIL_MAILER and its details. Without it nobody can confirm their email.'),
            $check('Background work is running', $lastRun !== null && now()->subMinutes(5)->lessThan($lastRun), 'Start the scheduler and the queue worker. See Background work.'),
            $check('Services can reach us', str_starts_with($webhooks, 'https://') && ! preg_match('/localhost|127\.0\.0\.1|\.test\b/', $webhooks), 'Set CALLING_WEBHOOK_BASE_URL to your public https:// address, or call reports never arrive.'),
            $check('The AI voice service is ready', $voiceKey !== 'fake' && (bool) $voice?->configured(), 'Add the keys of the voice service in use, or switch on the Services page.'),
            $check('Phone lines are real', config('calling.default_telephony_provider') !== 'fake' && (bool) $carrier?->configured(), 'Set CALLING_TELEPHONY_PROVIDER and the keys of the carrier in use.'),
            $check('There is a shared number to call from', PhoneNumber::withoutGlobalScopes()->where('shared', true)->where('status', 'active')->exists(), 'Add one on the Numbers page. New customers call from it.'),
            $check('Payments are live', str_starts_with($paystack, 'sk_live_'), $paystack === '' ? 'Add PAYSTACK_SECRET_KEY.' : 'PAYSTACK_SECRET_KEY is a test key, so no real money is taken.'),
            $check('Calls can be read by AI', filled(config('ai.providers.openai.key')), 'Add OPENAI_API_KEY for the Command Center and appointments.', false),
            $check('Your company is named on the legal pages', filled(config('calling.company.name')) && filled(config('calling.company.email')), 'Set COMPANY_NAME and SUPPORT_EMAIL.', false),
        ];
        if ($voiceKey === 'elevenlabs') {
            $checks[] = $check('ElevenLabs reports are trusted', filled(config('calling.providers.voice_agent.elevenlabs.credentials.webhook_secret')), 'Set ELEVENLABS_WEBHOOK_SECRET, or call reports are refused.');
        }

        return $checks;
    }
}
