# Mobile API: what is ready for the app

This answers `iCaller mobile API specification` (30 December 2026). The endpoints follow it field by field.
This page lists only what is different, what is not ready, and the answers to its questions.

## Connect

| | |
|---|---|
| Base address | `https://icaller.app/api/mobile/v1` |
| Everything else | As in the specification: headers, errors, paging, idempotency, `camelCase` |

The paths in the specification are added to the base address, for example `GET https://icaller.app/api/mobile/v1/me`.
Do not use `/api/v1`. That is our customers' own API and it does not accept the app's sign-in.

Send `Accept: application/json`. IDs are strings of digits.

## What is ready

| Endpoints | Status |
|---|---|
| 1 to 9, 11 to 18, 20 to 25, 30 to 56 | Ready |
| 10 Google sign-in | Built. Answers `503 unavailable` until Google client IDs are set on the server |
| 19 `PATCH {ws}` routing | Accepts `ai` only. `team-first` and `team-only` answer `503 unavailable` |
| 26 to 29 Live calls in the app | Not built. Always `503 unavailable` |
| Push messages | Normal alerts are built. `incoming_call` and `call_cancelled` are not |

`GET /app/config` also returns `features`, so the app can hide what is not ready:

```json
{ "features": { "googleSignIn": false, "callMeWithCode": false, "answerInApp": false } }
```

## What the app must change or add

1. **Network layer.** Test build 2 has sample data only. It has no API address and makes no requests.
2. **Tokens in secure storage** (for example `expo-secure-store`). Access tokens last 15 minutes. On `401 token_expired`, refresh once and repeat the request. On `401 token_invalid`, go to sign-in. Refresh one request at a time: an old refresh token used again after 60 seconds ends the session.
3. **The code is sent by email, not SMS.** The challenge has an extra field `channel`: `email`, or `authenticator` when the person uses an authenticator app. Show "We sent a code to your email" or "Enter the code from your authenticator app". "Call me instead" answers `503`, so hide it.
4. **Recovery codes** work only for people with an authenticator app.
5. **Resetting a password** needs `email` as well as `token`. The link in the email opens our website, where the reset can also be finished.
6. **"Includes 20 free test calls" is wrong.** New accounts get a free trial of 7 days with up to 60 minutes of calls. The dashboard, billing and estimate answers have an extra `trial` field: `{ "endsAt": "…", "minutesLeft": 42 }`, or `null` when there is no trial. `minutesLeft` is `null` when there is no limit.
7. **Push.** Send the Expo push token (`ExponentPushToken[…]`) as `pushToken`, not the raw Firebase or Apple token. The Firebase and Apple keys go into the Expo project. We found no Firebase set-up in the test build.
8. **Product name.** The build says "iCaller". The product is **iCall**, at icaller.app. Please change the name shown in the app.
9. **Money is in US dollars** for every workspace. `amount` is in cents: `1845` is $18.45. Always show the currency that is sent.

## Small differences

**Workspace**
- `phone` is `null` when the business has no number of its own. Hide "the number customers ring" then.
- `country` can be `null` for a workspace made on the web. Its time zone is then `UTC`.
- `openingHours`, `breaks`, `services` and `appointmentLengths` are set on the website, under Appointments, Opening hours. `opens` and `bookableFrom` are the same.

**Calls**
- `transcriptTimed` is an extra field. When `false`, the `at` times are estimates, so do not highlight lines while playing.
- `answeredBy` is always `null`, as the AI takes every call.
- Recording links last one hour and support skipping. The content type can be `audio/wav`, `audio/mpeg`, `audio/mp4` or `audio/ogg`.
- `waveform` is 62 equal values when the shape cannot be worked out.
- A call that needs a person stops counting as waiting after 30 days.

**Campaigns**
- `attempts` in `campaign-options` has one choice. How often people are tried again is set for each account by us. You can hide the step when there is one choice.
- `hoursId` can be a value that is not in the options, such as `08:30-18:00`, for a campaign made on the web.
- Launch errors use the field names `setup.agentId`, `setup.listId`, `setup.hoursId` and `setup.days`.
- Calls follow the clock of the person being called when we know their country, otherwise the campaign's.
- A new account starts with one agent, Grace. It can take a minute before `agents` lists it.

**Contacts**
- Validation errors in a list use names like `contacts.0.phone`. A wrong number does not fail a list. It comes back in `skipped`.

**Appointments**
- `hasTime` is an extra field. When `false`, only the day was agreed on the call. The status is `pending` and `start` is the opening time. Ask the person to choose a time.
- Moving an appointment that is over or cancelled makes a new one. The answer has a new `id`, and the old one stays as it was.
- `number` is the same as `id`. It counts up but can skip numbers.

**Figures**
- `estimatedRevenue` is `null`. Hide the card.
- `estimatedCallsLeft` is `null` when nothing limits the calls.
- `usage` can have two lines with the same label when the price changed during the month. Nothing is charged for "Free trial calls".
- `forwarding` is never sent.

**Deleting an account**
- Answers `409 invalid_state` while the person still pays monthly for a phone number. Show the message.
- Everything is erased within 8 days. `completesBy` gives the date.

**Too many requests**
- `429` always has `Retry-After`. Sign-in allows 6 tries a minute for one email. A new code can be asked for after 42 seconds.

## Answers to the decisions

| # | Answer |
|---|---|
| 1 | The phone companies are chosen on the server and can differ by country. The app does not need to know |
| 2, 3 | Not decided yet. For now the AI answers every call and the app sends an alert |
| 4 | `https://icaller.app/api/mobile/v1`. The domain is ours |
| 5 | Set by us for each plan. Always use what the server sends |
| 6 | Below $5.00. `lowCreditThreshold` has the amount |
| 7 | Revenue is not shown. Success rate is the share of answered calls that ended in interest, a booking or a request to be called back |
| 8 | Compared with yesterday. It is `0` when there were no calls on one of the days |
| 9 | Staff may do everything except change who answers calls |
| 10 | Yes. A blocked number stays blocked after the contact is removed. Please change the warning in the app |
| 11 | Yes. "Book again" makes a new appointment |
| 12 | Not decided yet. Nothing is deleted by age today |
| 13 | The business is responsible, under the Calling Rules. Legal advice for each country is still needed |

## Pages the app links to

`GET /app/config` returns these, so do not write them into the app: `/billing`, `/delete-request`, `/terms`, `/privacy`, `/calling-rules`.

`termsVersion` is stored exactly as sent. Send the date shown on the terms page as `YYYY-MM-DD`.
