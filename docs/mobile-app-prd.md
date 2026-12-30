# iCall mobile app: product requirements

| | |
|---|---|
| Version | 1.0 draft |
| Date | 30 December 2026 |
| Platforms | Android (Google Play) first, then iOS (App Store) |
| Based on | The existing iCall web app, its `/api/v1` API and the Capacitor Android shell in `android/` |

Items marked **Proposed** are recommendations that still need a decision. Everything under *What exists today* was taken from the code.

## 1. Summary

iCall is an AI agent that phones a business's customers and answers when they call back. It reminds, follows up, surveys and books appointments, then records what each person said.

The mobile app puts that in the owner's pocket: see what happened on calls, act on what needs a person, start and stop campaigns, and **be rung when a customer calls back**.

## 2. Problem and goals

**Problem.** Owners of small businesses work from their phones. Today they must open a website to learn that a customer called back, asked for help or moved an appointment. Nothing rings or alerts them; urgent calls reach the workspace owner by email only.

**Goals**

1. The owner knows within seconds that a customer is calling back.
2. Anything needing a person is seen the same day.
3. A campaign can be started, watched and stopped from the phone.
4. The app works well on low-cost Android phones and unreliable mobile data.

**Not goals for version 1**

- Replacing the admin pages. Platform administration stays on the web.
- Building agents with every advanced option on a small screen.
- Offline calling. Calls are placed by the server, not the handset.

## 3. Users

| User | Needs |
|---|---|
| Owner (clinic, school, shop, lender and so on) | Know who said yes, who needs a person, what it cost |
| Admin of a workspace | Manage campaigns, contacts, numbers and team |
| Member of staff | Follow up calls and appointments |

First market: Nigeria and the rest of Africa. The product must work for every country.

## 4. What exists today

### Web app
Sign up and sign in (with two-step sign-in), setup questions, dashboard, AI agents and test calls, contacts and contact lists, campaigns, live calls, call history and detail, appointments, Command Center (ask questions about your calls), phone numbers, integrations, developer API keys, billing with Paystack, team members and invitations, settings.

### API (`/api/v1`)

| Area | Available |
|---|---|
| Accounts | Register, sign in, sign out, forgot password, resend verification, current user and workspaces |
| Tokens | Per-device, valid 90 days, sent as `Authorization: Bearer` |
| Dashboard, settings, billing | Read dashboard and billing; read and update settings |
| Agents | List, create, read, update, delete, publish, test call |
| Numbers | List, search, buy, request own, verify, connect, set who answers, remove |
| Contacts and lists | List, create, import, update, delete, do-not-call, consent |
| Campaigns | List, create, start, pause, add contacts |
| Calls | List, live, detail |
| Appointments | List, read, update |

### Mobile
A Capacitor Android shell (`com.supremeweb.aicalling`) that loads the hosted web app and shows an offline page when it cannot connect. Its name comes from `APP_NAME`. There is **no iOS project**, **no push notification** and **no in-app calling**.

## 5. Approach

**Proposed:** keep the Capacitor shell and add native features to it. The screens already exist and work on a phone, so the effort goes into what a website cannot do: push alerts, ringing, biometrics and contacts import.

The alternative, a fully native app over the API, gives a smoother feel but means building every screen twice. Revisit it if the shell proves too slow on low-cost phones.

Note that the shell signs in through the web session, while the API uses tokens. Push registration must work with whichever the app uses.

## 6. Features

Priority: **P0** needed to launch, **P1** soon after, **P2** later.

### 6.1 Account
| Feature | Priority |
|---|---|
| Sign up, sign in, two-step sign-in, password reset | P0 |
| Stay signed in; sign out this device | P0 |
| Delete my account from inside the app (store requirement) | P0 |
| Unlock with fingerprint or face | P1 |
| Switch workspace | P0 |

### 6.2 Home
| Feature | Priority |
|---|---|
| Today's calls, answered rate, appointments, credit left | P0 |
| "Needs you" list: urgent calls, requests for a person, unanswered questions | P0 |
| Command Center chat | P1 |

### 6.3 Calls
| Feature | Priority |
|---|---|
| Live calls, history, search and filters | P0 |
| Call detail: summary, transcript, answers, outcome | P0 |
| Play recording, where one was kept | P1 |
| Call the person back with the phone's own dialler | P0 |

### 6.4 Campaigns, agents and contacts
| Feature | Priority |
|---|---|
| Campaign list, progress, start and pause | P0 |
| Create a campaign | P1 |
| Edit an agent's greeting, voice and facts; test call | P1 |
| Add a contact; do-not-call | P0 |
| Import chosen contacts from the phone, only after permission, with consent recorded | P1 |

### 6.5 Appointments
| Feature | Priority |
|---|---|
| Upcoming list, mark attended, moved or cancelled | P0 |
| Reminder notification; add to phone calendar | P1 |

### 6.6 Billing
See section 10 before building.

## 7. Call-backs and ringing

Today, when a customer calls back, the AI answers and the owner is not told. Each number that belongs to one workspace gets a setting:

| Setting | Behaviour | Priority |
|---|---|---|
| **AI answers** (default) | The AI takes the call. The owner gets an alert with the caller's name. | P0 |
| **Ring me first** | The app rings. If nobody answers in about 20 seconds, the AI takes the call. | P2 |
| **Only me** | The app rings. A missed call is listed as missed. | P2 |

Rules:
- Ring every signed-in member who has ringing turned on; the first to answer takes the call.
- Shared numbers never ring a customer's phone in the first version.
- A caller is never left with silence: if the app cannot be reached, fall back to the AI.
- Quiet hours and a per-person on/off switch.

**Platform limits**

| Where | What is possible |
|---|---|
| Website, open | Sound and on-screen card |
| Website, closed | An ordinary notification, no continuous ring |
| Android | Full-screen incoming call using high-priority push (Firebase). Android restricts full-screen alerts to calling and alarm apps. |
| iOS | A phone-style ring (PushKit and CallKit) only for a real call that can be answered in the app. An alert alone is a normal notification. |

**Answering in the app** (P2) needs live audio in the app and a way to pass the incoming call to it before the AI takes it.

**To confirm first:** whether the Nigerian carrier (Africa's Talking) can ring the app and then hand the call to the AI. This decides whether "Ring me first" works for Nigerian numbers.

**Proposed cheaper step:** forward the call to the owner's ordinary phone number, then to the AI if unanswered. No app work, but the forwarded minutes are paid for.

## 8. Notifications

| Event | Default | Priority |
|---|---|---|
| A customer is calling or has just called | On | P0 |
| A call needs attention (urgent, asked for a person) | On | P0 |
| Missed call | On | P0 |
| Credit low or used up | On | P0 |
| Campaign finished or paused | On | P1 |
| Appointment tomorrow | On | P1 |
| Weekly report | On | P2 |

Each can be switched off. Lock-screen text must not show what a customer said.

## 9. Server work needed

The API does not yet cover these:

1. Register and remove a device for push notifications.
2. Send push notifications alongside today's emails.
3. Delete an account.
4. Update profile and password.
5. Command Center questions and answers.
6. Team members and invitations.
7. Starting a top-up, if payment is offered in the app.
8. Per-number ringing setting, and the call routing behind it (section 7).
9. A minimum app version, so old builds can be asked to update.

## 10. Payments and store rules

**This is the largest store risk.** Apple and Google generally require their own in-app purchase, and take a share, for digital credit bought inside an app. Some services used by businesses are treated differently. Selling call credit through Paystack inside the app may get it rejected.

| Option | Effect |
|---|---|
| **Proposed:** no buying in the app; show the balance only | Simplest to get approved |
| Use Apple and Google in-app purchase | Easiest for users; the store takes a share |
| Paystack inside the app | Only after confirming the current rules allow it |

Read the current rules of both stores before deciding, including what the app may say about buying on the web.

Other store requirements:
- Apple often rejects apps that are only a wrapped website. Push, ringing and biometrics must be real and useful.
- Privacy policy link, data safety form (Google) and privacy labels (Apple).
- Account deletion in the app, and a web address for requesting it (Google).
- A demo account for reviewers, which places no real calls.
- A clear statement that users may only call people who agreed to be called.

## 11. Quality requirements

Targets are **proposed**.

| Area | Requirement |
|---|---|
| Speed | First screen usable within 3 seconds on a mid-range Android phone over 4G |
| Weak network | Clear offline and retry states; no action sent twice |
| Size | Download under 25 MB |
| Support | Android 8 and later (as the shell is set now), iOS 16 and later |
| Accessibility | Readable at large text sizes; touch targets at least 44 points; light and dark |
| Time and money | Times in the user's time zone; phone numbers with country codes |
| Reliability | 99.5% of sessions without a crash |

## 12. Security and privacy

- HTTPS only in release builds; the plain-http option is for development.
- Tokens kept in the Android Keystore or iOS Keychain.
- A workspace sees only its own data.
- Ask for microphone, contacts and notification permission only when the feature is used.
- Vendor names and shared phone numbers are never shown to customers.
- Respect consent, do-not-call and calling hours exactly as the web app does.

## 13. Release plan

| Phase | Contains | Done when |
|---|---|---|
| 1. Android alerts | Shell, push, "needs you", account deletion | Published on Google Play |
| 2. iOS | iOS project (needs a Mac and an Apple developer account), same features | Published on the App Store |
| 3. Phone features | Biometrics, contact import, calendar, campaign creation | |
| 4. Ringing and answering | "Ring me first" and "Only me" | Works with every carrier offered |

Decide the final app ID **before** the first upload; it cannot be changed afterwards.

## 14. Acceptance criteria for version 1

1. A new person can sign up, confirm their email and reach the home screen.
2. When a customer calls a workspace's number, its members get a notification naming the caller within 10 seconds.
3. Tapping it opens that call.
4. A running campaign can be paused from the phone, and no further calls start.
5. A person marked do-not-call is never called afterwards.
6. With no connection, the app says so and recovers when the connection returns.
7. An account can be deleted from inside the app.

## 15. Measures of success

- Share of active workspaces using the app each week.
- Time from an urgent call to the owner opening it.
- Share of call-backs seen the same day.
- Crash-free sessions and store rating.

## 16. Open questions

1. Is answering calls in the app needed at launch, or is an alert enough?
2. Will credit be sold inside the app, and how?
3. Should the app ID change from `com.supremeweb.aicalling`?
4. Is the brand "iCall" or "iCaller" (the domain is `icaller.app`), and is the name free in both stores?
5. Which languages beyond English are needed at launch?
