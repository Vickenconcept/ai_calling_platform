# For developers

A Laravel app with Vue pages (Inertia). The calling code is in `app/Calling`, one folder for each concern:

| Folder | What it does |
|---|---|
| `Providers` | One class for each outside service. Nothing else talks to them |
| `Contracts` | What a carrier or voice service must be able to do |
| `Registry` | Finds the right service for a workspace |
| `Campaigns`, `Compliance` | Who is called, when, and whether they may be |
| `Calls` | Placing a call and recording how it went |
| `Inbound` | Who answers an incoming call |
| `Numbers` | Buying, connecting, choosing and charging for numbers |
| `Billing`, `Payments` | Credit, trial, usage and Paystack |
| `Outbox` | Work after a call: billing, notices, reading. Each part retried alone |
| `Webhooks` | Reports from services: checked, saved, then processed |
| `Support` | Errors, settings, phone rules |
| `Tenancy` | Keeps each workspace's data apart |

## Rules to keep

- Every table with customer data has `team_id`, and its model uses `BelongsToTenant`.
- Work outside a page (jobs, webhooks) runs inside `TenantContext::run()`. That is also how Errors knows whose account it was.
- Money rows in `usage_entries` are only added, never changed. The balance is their sum.
- Catch a failure at the edge of its part, record it with `FailureLog::record()`, and let the rest go on.

## Adding a service

Write one class that implements `TelephonyProvider` or `VoiceAgentProvider`, add its keys to `config/calling.php`, and one line in `CallingServiceProvider`. It then shows on the Services page.

## Tests

```
php artisan test --compact
```

They use pretend services, so they never call anyone or spend money. More detail is in `docs/architecture.md`.
