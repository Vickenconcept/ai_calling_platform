<?php

use App\Calling\Billing\RecordCallUsage;
use App\Calling\Insights\QueueCallAnalysis;
use App\Calling\Outbox\NotifyCallCompleted;
use App\Calling\Payments\PaystackGateway;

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
            // ElevenLabs conversational agents. One workspace webhook (set once in its dashboard) sends the reports.
            'elevenlabs' => [
                'credentials' => [
                    'api_key' => env('ELEVENLABS_API_KEY'),
                    'webhook_secret' => env('ELEVENLABS_WEBHOOK_SECRET'),
                    // Proves an incoming-call question really came from ElevenLabs. Put the same value in the agent's request header.
                    'inbound_secret' => env('ELEVENLABS_INBOUND_SECRET'),
                ],
                'options' => [
                    'base_url' => env('ELEVENLABS_BASE_URL', 'https://api.elevenlabs.io'),
                    'default_voice_id' => env('ELEVENLABS_DEFAULT_VOICE_ID', 'cjVigY5qzO86Huf0OWal'),
                    // How soon the agent speaks after the caller stops: patient, normal or eager.
                    'turn_eagerness' => env('ELEVENLABS_TURN_EAGERNESS', 'normal'),
                    // Seconds of caller silence before the call is ended.
                    'silence_end_call_seconds' => (int) env('ELEVENLABS_SILENCE_END_CALL_SECONDS', 20),
                ],
            ],
            // SignalWire's own AI agent. It shares the SignalWire account used for numbers.
            'signalwire' => [
                'credentials' => [
                    'project_id' => env('SIGNALWIRE_PROJECT_ID'),
                    'api_token' => env('SIGNALWIRE_API_TOKEN'),
                    'signing_key' => env('SIGNALWIRE_SIGNING_KEY'),
                ],
                'options' => [
                    'space' => env('SIGNALWIRE_SPACE'),
                    'default_voice' => env('SIGNALWIRE_VOICE', 'elevenlabs.rachel'),
                ],
            ],
        ],
        'telephony' => [
            'zernio' => [
                'credentials' => ['api_key' => env('ZERNIO_API_KEY')],
                'options' => [
                    'base_url' => env('ZERNIO_VOICE_BASE_URL', 'https://zernio.com/api'),
                    // The Zernio account is shared with other products: only numbers filed under this profile are ours.
                    'profile_id' => env('ZERNIO_PROFILE_ID'),
                    'profile_name' => env('ZERNIO_PROFILE_NAME') ?: (env('APP_ENV') === 'local' ? 'AI Calling Local' : 'AI Calling'),
                    'retell_sip_host' => env('ZERNIO_RETELL_SIP_HOST', 'sip.retellai.com'),
                    'retell_sip_port' => (int) env('ZERNIO_RETELL_SIP_PORT', 5060),
                    'retell_sip_transport' => env('ZERNIO_RETELL_SIP_TRANSPORT', 'tcp'),
                ],
            ],
            'signalwire' => [
                'credentials' => [
                    'project_id' => env('SIGNALWIRE_PROJECT_ID'),
                    'api_token' => env('SIGNALWIRE_API_TOKEN'),
                    'sip_username' => env('SIGNALWIRE_SIP_USERNAME', 'retell'),
                    'sip_password' => env('SIGNALWIRE_SIP_PASSWORD'),
                ],
                'options' => [
                    'space' => env('SIGNALWIRE_SPACE'),
                    'sip_domain' => env('SIGNALWIRE_SIP_DOMAIN'),
                    'inbound_resource_id' => env('SIGNALWIRE_INBOUND_RESOURCE_ID'),
                    'monthly_cents' => (int) env('SIGNALWIRE_NUMBER_CENTS', 50),
                ],
            ],
            // Numbers are requested by hand in Africa's Talking's dashboard. Calls connect with the account's
            // username and API key, or over a SIP trunk (the details it sends after approving one).
            'africastalking' => [
                'credentials' => [
                    'api_key' => env('AT_API_KEY'),
                    'sip_username' => env('AT_SIP_USERNAME'),
                    'sip_password' => env('AT_SIP_PASSWORD'),
                ],
                'options' => [
                    'username' => env('AT_USERNAME'),
                    'sip_host' => env('AT_SIP_HOST'),
                    'sip_transport' => env('AT_SIP_TRANSPORT', 'UDP'),
                ],
            ],
        ],
    ],

    /*
    | Getting numbers. Which carriers are offered depends on the country of the number wanted.
    | Zernio does not sell or reach Nigerian numbers, so Nigeria is routed elsewhere. The same list says
    | which carriers may dial into that country.
    */
    'numbers' => [
        'allow_purchase' => (bool) env('CALLING_ALLOW_NUMBER_PURCHASE', true),
        // Both are switches on the admin's Calling numbers page.
        'shared_enabled' => true,
        'own_for_all' => false,
        'markup_percent' => (int) env('CALLING_NUMBER_MARKUP_PERCENT', 0),
        // The least a workspace is charged a month for a number, in US cents.
        'monthly_fee_cents' => (int) env('CALLING_NUMBER_MONTHLY_FEE_CENTS', 500),
        // The carrier new numbers come from, chosen on the admin's Services page. Where it cannot sell
        // (see its adapter's countries), the default below is used instead.
        'main_carrier' => env('CALLING_MAIN_CARRIER', 'zernio'),
        // How many calls one number carries at once, and the pause between one call starting and the next
        // on the same number. A number can be given its own limit on the admin's Numbers page.
        'capacity' => [
            'default' => ['concurrent' => 20, 'gap_seconds' => 1],
            'africastalking' => ['concurrent' => 40, 'gap_seconds' => 1],
        ],
        'routing' => [
            'default' => ['zernio'],
            'countries' => [
                'NG' => ['africastalking'],
            ],
        ],
    ],

    // Public base URL providers call back (webhooks). Must be reachable from the internet in production.
    'webhook_base_url' => env('CALLING_WEBHOOK_BASE_URL'),

    // A person ringing back a shared number is answered by the workspace that last called them from it,
    // as long as that call was within this many days.
    'inbound' => [
        'callback_window_days' => (int) env('CALLING_CALLBACK_WINDOW_DAYS', 14),
    ],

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
        'analysis' => env('CALLING_QUEUE_ANALYSIS', 'calling-analysis'),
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
        'timezone' => 'UTC',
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
        // Someone in two campaigns is never rung by both at once, and gets this long between them.
        'same_person_gap_minutes' => (int) env('CALLING_SAME_PERSON_GAP_MINUTES', 30),
        'csv_max_rows' => 5000,
    ],

    // Free calls for a new account. Days 0 gives no trial; minutes 0 puts no limit inside the days.
    'trial' => [
        'days' => (int) env('CALLING_TRIAL_DAYS', 7),
        'minutes' => (int) env('CALLING_TRIAL_MINUTES', 60),
    ],
    // Test calls each workspace may place in any 60 minutes. The admin can change it on Platform → Prices.
    'test_calls_per_hour' => (int) env('CALLING_TEST_CALLS_PER_HOUR', 5),

    'billing' => [
        // Price charged per started minute, in cents. Placeholder until real provider costs are known.
        'price_cents_per_minute' => (int) env('CALLING_PRICE_CENTS_PER_MINUTE', 15),
        // Nobody calls or gets a number without credit. Not a server setting, so it cannot be left on by mistake.
        'allow_negative_balance' => false,
    ],

    /*
    | Buying call credit. To add a gateway, write a class implementing PaymentGateway and list it here.
    | Credit is kept in US cents; per_usd says what one dollar costs in each currency charged.
    */
    'payments' => [
        'gateways' => [
            'paystack' => PaystackGateway::class,
        ],
        'per_usd' => [
            'NGN' => (int) env('CALLING_NGN_PER_USD', 1500),
            'USD' => 1,
        ],
        'paystack' => [
            'secret_key' => env('PAYSTACK_SECRET_KEY'),
            'currency' => env('PAYSTACK_CURRENCY', 'NGN'),
        ],
    ],

    // The phone app. It talks to /api/mobile/v1 (see docs/mobile-api.md).
    'mobile' => [
        // Phones on an older version are asked to update before going on.
        'minimum_version' => ['android' => env('MOBILE_ANDROID_MIN_VERSION', '1.0.0'), 'ios' => env('MOBILE_IOS_MIN_VERSION', '1.0.0')],
        'latest_version' => ['android' => env('MOBILE_ANDROID_LATEST_VERSION', '1.0.0'), 'ios' => env('MOBILE_IOS_LATEST_VERSION', '1.0.0')],
        'store_url' => [
            'android' => env('MOBILE_ANDROID_STORE_URL', 'https://play.google.com/store/apps/details?id=com.supremeweb.icaller'),
            'ios' => env('MOBILE_IOS_STORE_URL'),
        ],
        // Below this much credit (US cents) the app warns that it is running low.
        'low_credit_cents' => (int) env('MOBILE_LOW_CREDIT_CENTS', 500),
        // What one person is expected to cost in minutes, until a workspace has calls of its own to go by.
        'estimated_minutes' => 2,
        // The OAuth client ids of the apps, comma separated. Without one, Google sign-in is off.
        'google_client_ids' => array_values(array_filter(array_map('trim', explode(',', (string) env('MOBILE_GOOGLE_CLIENT_IDS', ''))))),
        // Alerts go through Expo's push service. The token is only needed when it is switched on in the Expo account.
        'push_url' => 'https://exp.host/--/api/v2/push/send',
        'expo_access_token' => env('EXPO_ACCESS_TOKEN'),
        // Days between an owner deleting their account and everything in it being erased.
        'erase_after_days' => 7,
    ],

    // Who runs the platform, as named on the privacy policy and terms.
    'company' => [
        'name' => env('COMPANY_NAME'),
        'email' => env('SUPPORT_EMAIL'),
    ],

    // Reading finished calls for complaints and requests. The limit is per workspace per month; 0 turns it off.
    'analysis' => [
        'model' => env('OPENAI_MODEL', 'gpt-4o-mini'),
        'monthly_limit' => (int) env('CALLING_ANALYSIS_MONTHLY_LIMIT', 500),
        // Questions a workspace may ask the assistant each month.
        'chat_monthly_limit' => (int) env('CALLING_CHAT_MONTHLY_LIMIT', 300),
    ],

    // Outbox topic => handlers (invoked by DispatchOutboxJob, each independently retried).
    'outbox_handlers' => [
        'call.completed' => [
            RecordCallUsage::class,
            NotifyCallCompleted::class,
            QueueCallAnalysis::class,
        ],
    ],
];
