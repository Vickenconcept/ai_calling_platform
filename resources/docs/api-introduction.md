Build on the calling platform from your own server, a website or a phone app. Everything the web app does with agents, contacts, campaigns, calls and appointments is available here, as plain JSON over HTTPS.

## Quick start

**1. Get a token.** Two kinds work, and both are sent the same way:

| Use it for | How to get it | Lasts |
| --- | --- | --- |
| **A phone or web app where a person signs in** | `POST /auth/login` with email and password | 90 days, then sign in again |
| **Your own server or an integration** | Create an *API key* on the **Developers** page of the dashboard. It is shown once. | Until you delete it |

An API key belongs to one workspace, can be made *read-only*, and cannot reach any other workspace. It is the safer choice for anything that runs without a person present.

**2. Send it on every request.**

```http
Authorization: Bearer YOUR_TOKEN
Accept: application/json
```

**3. Find your workspace.** Most paths start with `/workspaces/{workspace}`, where `{workspace}` is the workspace's `slug`. `GET /me` lists the workspaces a person belongs to.

```bash
curl https://YOUR-DOMAIN/api/v1/me \
  -H "Authorization: Bearer YOUR_TOKEN"

curl https://YOUR-DOMAIN/api/v1/workspaces/acme-clinic/calls \
  -H "Authorization: Bearer YOUR_TOKEN"
```

## Place a first call

A call starts from a test call or a campaign:

1. `POST /workspaces/{workspace}/agents` to create an agent.
2. `POST /workspaces/{workspace}/agents/{agent}/test-call` rings the workspace's own confirmed phone, so you hear it yourself. It answers with the `id` of the call; follow it with `GET /workspaces/{workspace}/test-calls/{call}`.
3. For real calls: `POST /workspaces/{workspace}/contacts`, then `POST /workspaces/{workspace}/campaigns`, then `POST .../campaigns/{campaign}/contacts`, then `POST .../campaigns/{campaign}/start`.
4. Read the results with `GET /workspaces/{workspace}/calls` and `GET /workspaces/{workspace}/appointments`.

## Rules every request follows

**Phone numbers** are international (E.164): `+2348031234567`. A local number such as `0803 123 4567` is only read when the workspace's country is set (`PUT /workspaces/{workspace}/settings` with `country`); otherwise it is refused with `422`, so send the `+` form to be safe.

**Errors** come back as JSON with an HTTP status you can act on:

| Status | Meaning |
| --- | --- |
| `401` | No token, or the token is wrong, expired or deleted. Sign in again. |
| `403` | The token cannot do this: the email is not verified, it is a read-only key, the key belongs to another workspace, or the person is not in the workspace. |
| `404` | It does not exist, or it belongs to another workspace. The two look the same on purpose. |
| `422` | Something sent was not valid. `errors` names each field. |
| `429` | Too many requests. Wait for the number of seconds in the `Retry-After` header. |

```json
{
  "message": "The phone field is required.",
  "errors": { "phone": ["The phone field is required."] }
}
```

**Lists** hold 25 or 50 items a page. Ask for another with `?page=2`. Each answer has `data`, `links` (`first`, `last`, `prev`, `next`) and `meta` (`current_page`, `last_page`, `per_page`, `total`).

**Limits.** Each token may make 120 requests a minute. Signing in and registering are limited to 6 a minute, and buying or searching numbers is limited further. Answers carry `X-RateLimit-Remaining`.

**Dates** are ISO 8601 in UTC, such as `2026-03-02T09:30:00.000000Z`. Appointments also carry the local `date` and `time` in the workspace's time zone.

**Money** is whole US cents: `balance_cents: 2500` is $25.00. A top-up paid in another currency, such as naira, is converted into US cents.

**Live updates.** There is no push channel yet. To show calls as they happen, call `GET /workspaces/{workspace}/calls/live` every few seconds.

## Building a mobile app

- **Sign in** with `POST /auth/login` and a `device_name` such as `Ada's iPhone`. Keep the `token` in the **iOS Keychain** or **Android Keystore** (encrypted storage), never in plain preferences or logs.
- **Two-step sign-in.** If the account uses an authenticator app, the first attempt answers `422` with an error on `code`. Ask for the 6-digit code and send the same request again with `code` (or one `recovery_code`).
- **New accounts** use `POST /auth/register`. The person must open the link in the email before workspace endpoints answer; until then they return `403`. `POST /auth/verification` sends the email again.
- **Expiry.** A device token lasts 90 days. When any request answers `401`, clear the stored token and show the sign-in screen.
- **Several workspaces.** `GET /me` returns them all. Keep the chosen `slug` and use it in every path.
- **Sign out** with `POST /auth/logout`. It ends this device only.
- **Offline and retries.** `GET` requests are always safe to repeat. Creating things (`POST`) is not idempotent: if a request times out, read the list before sending it again so nothing is made twice.
- **Calls.** To let a person hear their agent, send a test call. The workspace's own phone is rung; the app never connects audio itself.
