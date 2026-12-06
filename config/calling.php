<?php

use App\Calling\Billing\RecordCallUsage;
use App\Calling\Outbox\NotifyCallCompleted;

return [
    /*
    |--------------------------------------------------------------------------
    | Providers
    |--------------------------------------------------------------------------
    | Defaults for the platform ("managed" mode: we supply numbers and minutes).
    | A tenant can override per provider with their own credentials ("byo" mode)
    | through the Integrations page. Locally both default to the sandbox ("fake")
    | adapters, which never place a real call or spend money.
    */
    'default_voice_provider' => env('CALLING_VOICE_PROVIDER', 'fake'),
    'default_telephony_provider' => env('CALLING_TELEPHONY_PROVIDER', 'fake'),

    'providers' => [
        'voice_agent' => [
            'retell' => [
                'credentials' => ['api_key' => env('RETELL_API_KEY')],
                'options' => [
                    'base_url' => env('RETELL_BASE_URL', 'https://api.retellai.com'),
                    'default_voice_id' => env('RETELL_DEFAULT_VOICE_ID', 'retell-Cimo'),
                ],
            ],
        ],
        'telephony' => [
            'krosai' => [
                'credentials' => ['api_key' => env('KROSAI_API_KEY'), 'sip_username' => env('KROSAI_SIP_USERNAME'), 'sip_password' => env('KROSAI_SIP_PASSWORD')],
                'options' => ['sip_termination_uri' => env('KROSAI_SIP_URI')],
            ],
            'pressone' => [
                'credentials' => ['api_key' => env('PRESSONE_API_KEY'), 'sip_username' => env('PRESSONE_SIP_USERNAME'), 'sip_password' => env('PRESSONE_SIP_PASSWORD')],
                'options' => ['sip_termination_uri' => env('PRESSONE_SIP_URI')],
            ],
            'vonage' => [
                'credentials' => ['api_key' => env('VONAGE_API_KEY'), 'api_secret' => env('VONAGE_API_SECRET')],
                'options' => [],
            ],
        ],
    ],

    // Public base URL providers call back (webhooks). Must be reachable from the internet in production.
    'webhook_base_url' => env('CALLING_WEBHOOK_BASE_URL'),

    // Global emergency stop: no call is placed while true.
    'kill_switch' => (bool) env('CALLING_KILL_SWITCH', false),

    /*
    | Queues. One per concern so a backlog or outage in one never starves another.
    | Run them with separate workers (see docs/architecture.md).
    */
    'queues' => [
        'campaigns' => env('CALLING_QUEUE_CAMPAIGNS', 'calling-campaigns'),
        'voice' => env('CALLING_QUEUE_VOICE', 'calling-voice'),
        'telephony' => env('CALLING_QUEUE_TELEPHONY', 'calling-telephony'),
        'webhooks' => env('CALLING_QUEUE_WEBHOOKS', 'calling-webhooks'),
        'billing' => env('CALLING_QUEUE_BILLING', 'calling-billing'),
        'notifications' => env('CALLING_QUEUE_NOTIFICATIONS', 'calling-notifications'),
    ],

    'circuit' => [
        'threshold' => (int) env('CALLING_CIRCUIT_THRESHOLD', 5),
        'open_seconds' => (int) env('CALLING_CIRCUIT_OPEN_SECONDS', 60),
    ],

    // Retry backoff (seconds) for provider calls inside a job.
    'job_backoff' => [10, 30, 90, 300, 900],

    'defaults' => [
        'calling_hours_start' => '09:00',
        'calling_hours_end' => '17:00',
        'calling_days' => [1, 2, 3, 4, 5],
        'timezone' => 'Africa/Lagos',
        'max_concurrent' => 2,
        'daily_call_limit' => 100,
        'calls_per_minute' => 10,
        'max_attempts' => 2,
        'retry_interval_minutes' => 240,
        'retry_backoff_multiplier' => 2,
        'max_call_seconds' => 600,
    ],

    // Hard ceilings per tenant regardless of campaign settings.
    'limits' => [
        'tenant_max_concurrent' => (int) env('CALLING_TENANT_MAX_CONCURRENT', 5),
        'tenant_calls_per_minute' => (int) env('CALLING_TENANT_CALLS_PER_MINUTE', 20),
        'scheduler_batch_size' => 25,
        'csv_max_rows' => 5000,
    ],

    'billing' => [
        // Price charged per started minute, in cents. Placeholder until real provider costs are known.
        'price_cents_per_minute' => (int) env('CALLING_PRICE_CENTS_PER_MINUTE', 15),
        'allow_negative_balance' => (bool) env('CALLING_ALLOW_NEGATIVE_BALANCE', false),
    ],

    // Outbox topic => handlers (invoked by DispatchOutboxJob, each independently retried).
    'outbox_handlers' => [
        'call.completed' => [
            RecordCallUsage::class,
            NotifyCallCompleted::class,
        ],
    ],
];
