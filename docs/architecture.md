# Architecture

How the app works for the people who use and run it is in `docs/guide`, also shown on the admin's Guide page.

This is a **modular Laravel monolith** with the seams of a set of services. It is **not yet split into
separate deployables**. That is a deliberate first step, explained below, and the document is honest about
which protections exist today and which only become real once a module is actually pulled out.

## What the product is

A multi-tenant AI calling platform. A tenant (a Laravel *team*, i.e. a workspace) configures AI agents,
uploads contacts, and runs campaigns; the platform places the calls, records transcripts and summaries,
tracks consent and do-not-call, and bills usage. It is reconceived from Socifusion's AI calling feature
(same Retell voice layer, same compliance gate and retry ideas) but nothing is coupled to Socifusion and
nothing depends on Zernio.

## Provider independence (the core design rule)

Everything outside `app/Calling/Providers` talks only to two contracts:

| Contract | Responsibility | Adapters today |
|---|---|---|
| `VoiceAgentProvider` | agent definitions, the live conversation, transcripts, recordings, events | `retell` (real, ported from Socifusion), `fake` (sandbox) |
| `TelephonyProvider` | numbers (search, buy, release), SIP trunks, identity checks | `zernio` (rest of world), `africastalking` (Nigeria; numbers added by hand), `fake` (sandbox) |

Vendor payloads never leave an adapter: calls, events and states cross the boundary as neutral DTOs
(`CallRequest`, `CallState`, `ParsedEvent`, `SipTrunk`, ...). Adding a provider means writing one class and
one `registerTelephony()` line in `CallingServiceProvider`; no caller changes. The tests prove it with a
fake adapter registered at runtime.

`ProviderRegistry` resolves a provider **per tenant**: the tenant's own credentials if they connected their
own account (`mode = byo`, stored encrypted in `provider_settings`), else the platform's (`managed`). A tenant
can also choose its default voice engine and carrier. This is how both operating models coexist; launching
managed-only first just means the BYO screen is not promoted yet.

Telephony and voice are separate because number coverage varies by country and carrier, but the voice layer does not care. A number from any carrier that offers SIP
(Zernio, or a tenant's own) is imported into Retell over a SIP trunk
(`TelephonyProvider::sipTrunk()` feeds `VoiceAgentProvider::importNumber()`), the same pattern Socifusion
uses with Zernio.

## Service boundaries

Each boundary is a namespace under `app/Calling` (or a queue) and could become its own service.

| Boundary | Code | Queue | Owns |
|---|---|---|---|
| API and dashboard | `app/Http`, `resources/js` | web | UI, auth, tenant context, validation |
| Campaign orchestrator | `Calling/Campaigns`, `Calling/Compliance`, `DispatchDueCampaignsJob` | `calling-campaigns` | who gets called when: calling hours, limits, retries, consent and DNC checks |
| Voice-agent gateway | `Calling/Calls/CallPlacer`, `AgentPublisher`, `PlaceCallJob`, Retell adapter | `calling-voice` | publishing agents, dialing |
| Telephony gateway | `TelephonyProvider` adapters, number management | `calling-telephony` | numbers, SIP trunks |
| Webhook ingestion | `Calling/Webhooks`, `ProcessProviderEventJob` | `calling-webhooks` | verify, store, ack fast; process asynchronously |
| Billing and usage | `Calling/Billing`, `usage_entries` | `calling-billing` | credits, per-minute charges |
| Notifications | `Calling/Outbox` handlers | `calling-notifications` | tenant-facing alerts (placeholder) |

## How a failure in one part does not stop the others

What exists **now** (verified by the test suite):

- **Separate queues per concern.** A backlog of failing webhooks cannot delay dialing, and a billing
  problem cannot hold up the next call. Run a dedicated worker per queue (see "Running it").
- **Retries with backoff.** Jobs use `calling.job_backoff` (10s to 15min). `PlaceCallJob` distinguishes
  retryable errors (network, 429, 5xx) from permanent ones (4xx), which fail at once.
- **Circuit breaker around every vendor.** `CircuitBreaker` is cache-backed and shared by all workers. After
  5 consecutive retryable failures a provider's circuit opens for 60s and calls fail fast with
  `ProviderUnavailable`; the job re-queues itself for when the circuit closes instead of burning attempts or
  hammering a struggling vendor. 4xx responses do not trip it (our bug is not their outage).
- **Idempotent webhooks.** The front door verifies the signature, writes the raw event to `provider_events`
  with a unique `event_key`, enqueues, and returns 200. Duplicates and provider retries are acknowledged but
  processed once. Processing itself is safe to repeat (`CallFinalizer` applies an outcome once; a later
  `analyzed` event only refines the record).
- **Idempotent dialing.** Every call has a unique idempotency key which is also sent to the provider, and
  `CallPlacer` refuses to dial a call that already has a provider call id, so a retried job cannot double-dial.
- **Transactional outbox.** When a call finishes, the outcome and a `call.completed` outbox row are written
  in one transaction. `OutboxDispatcher` delivers to handlers (billing, notifications) tracking each handler
  separately, so a failing notifier is retried with backoff **without re-running billing and without blocking it**.
- **Self-healing campaigns.** Calls stuck in flight past 30 minutes (lost webhook) are reaped so they stop
  holding concurrency slots; a call that never reached the provider does not use up the contact's attempts.
- **Kill switches** at platform and tenant level, checked by the compliance gate and again at dial time.
- **Tenant isolation.** See below.

What is **not** true yet, because it is still one deployable:

- One bad deploy, one PHP fatal, or a full database still takes everything down together.
- All modules share one database and one release cycle. Queues isolate load, not code.
- The circuit breaker state lives in the shared cache; if the cache is down the breaker degrades to "closed".
- No per-service autoscaling, no network boundary between modules, no per-service datastore.

## What we chose, and the trade-offs

**Modular monolith first, with queues as the seams.** Splitting into real microservices on day one buys
independent deploys and fault isolation at the price of distributed transactions, service discovery,
versioned APIs between services, per-service CI, tracing, and a much slower first release, all before the
domain boundaries have been proven by real traffic. The failure-isolation techniques that matter most for a
calling product (queues, backoff, breakers, idempotency, an outbox) work inside a monolith too, and they are
exactly what makes the later extraction mechanical rather than a rewrite.

**Module rules that keep extraction cheap.** Modules talk through contracts, DTOs and the outbox, never by
reaching into another module's tables or models: the webhook module only needs a provider key and a
provider call id; the scheduler only creates `calls` rows and dispatches a job; billing only reads outbox
payloads. Provider code is isolated behind the two contracts. Tenant context is explicit.

**Extraction order when it is time** (by blast radius and by differing scaling profile):
1. **Webhook ingestion** (stateless, spiky, must always answer fast): a tiny service that only verifies and
   writes to a queue or its own inbox table.
2. **Voice/telephony gateways**: move vendor adapters and the circuit breaker behind an internal HTTP/queue API.
3. **Campaign orchestrator**: the only module that needs a clock and tenant-wide limits.
4. **Billing/notifications**, consuming the outbox as a real message bus (SQS/Redis streams/Kafka) instead of a table.
Triggers to split: a module needs a different scaling shape, a different team, or its failures keep
hurting others despite queue isolation.

**Database queues locally, Redis/Horizon in production.** The dev default is the database driver; for
production use Redis with Horizon (one supervisor per queue name above) so each queue has its own
concurrency and alerts.

## Multi-tenancy

Tenant = Laravel team (workspace). Every calling table has `team_id`. Tenant-owned models use
`BelongsToTenant`, which:

- adds a global scope filtering on the tenant in `TenantContext`;
- fills `team_id` on create, and **throws** if a row would be created for another tenant or for no tenant;
- is set per request by `SetTenantContext` (after `EnsureTeamMembership`) and ordered **before route-model
  binding**, so `/{team}/calling/agents/{agent}` can only resolve that team's agents (404 otherwise).

Jobs and scheduler code run with no ambient tenant (they span tenants), so they use
`withoutGlobalScopes()` deliberately and filter by `team_id` explicitly, or wrap work in
`TenantContext::run($teamId, ...)`. That is the sharp edge of this design and the reason it is covered by tests.
Webhooks resolve the tenant from the call they refer to, never from the request.

## Compliance and safety, built in from the start

`ComplianceGate` runs before every campaign call: global and tenant kill switches, campaign state,
do-not-call flag, tenant suppression list, revoked consent, E.164 validity, allowed/blocked countries, attempt
cap, then deferrals (unknown time zone, calling hours and days **in the contact's own time zone**, credit,
daily limit). The scheduler adds concurrency (campaign and tenant) and per-minute rate limits. Opt-outs
spoken during a call add the number to the suppression list and record a consent event. Consent changes are
append-only in `consent_events`.

**Test calls** can only ring the owner's own number: there is no destination parameter anywhere, the number
must be saved and confirmed by the owner, and they are rate limited and respect the kill switches.

## Regional voices

A `VoiceProfile` is language + accent + voice, provider-neutral (`config/voice_profiles.php`). Per provider
the config records an honest support level (`native`, `approximate`, `unverified`, `unsupported`).
`VoiceProfileResolver` maps a profile onto a provider and returns warnings that are shown when an agent is
published. Nothing claims an accented voice exists at a vendor until someone has listened to it.
See `docs/regional-voices.md`.

## Running it

```
php artisan serve                       # or Laragon
npm run dev
php artisan schedule:work               # dispatches campaigns and the outbox every minute
# one worker per concern, so one cannot starve another:
php artisan queue:work --queue=calling-telephony   # connects numbers to the voice provider
php artisan queue:work --queue=calling-voice
php artisan queue:work --queue=calling-webhooks
php artisan queue:work --queue=calling-campaigns,calling-billing,calling-notifications,calling-analysis,default
```

## Countries

`config/countries.php` lists the supported countries (dialling code, main time zone, languages). A workspace
may set a home country; it only decides which voices are shown first, how local numbers are read and the
default campaign time zone. It never restricts which voices can be picked or which countries can be called.
Countries with several time zones use the main one unless a contact carries its own.

## Getting numbers

`config/calling.php` (`numbers.routing`) picks the carriers offered for the country of the number wanted:
Zernio by default, Africa's Talking for Nigeria, and bring-your-own SIP everywhere. A Nigerian contact is only
dialled from a Nigerian-capable carrier. Retell's own numbers do not cover Nigeria; imported SIP numbers
depend on the carrier. `NumberProvisioner`
records a number before paying for it, then `ConnectNumberJob` (queue `calling-telephony`) imports it into
the voice provider and retries on failure. Each vendor has its own circuit breaker.

Not built yet: charging the monthly rental after the first month.
