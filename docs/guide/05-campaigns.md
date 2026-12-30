# Campaigns

A campaign is one agent calling a group of people at set hours.

```flow
Draft -> Running -> Completed
```

Every minute the app looks at each running campaign and starts as many calls as the limits allow.

## What is checked before each call

These are checked when a person's turn comes, and **again just before dialing**, because things can change while a call waits:

1. Is calling switched on, for the platform and for the workspace?
2. Is the campaign still running, and is the account still active?
3. May this person be called? (do not call, refused, wrong number, blocked country)
4. Is there a line that can reach their country?
5. Is it calling hours **where that person lives**?
6. Is there credit for the call?
7. Is today's limit reached?

If the answer means *never*, the person is skipped and the reason is shown. If it means *not now*, they wait and the people behind them go first.

## Someone in two campaigns

Each campaign calls them, but never at the same time: once one campaign has called, the others wait {{same_person_gap}} minutes. When making a campaign, **Leave out people in another campaign** skips anyone in a campaign that is not finished yet.

## Filters and export

On a campaign's page, press a number at the top or pick a result to see only those people. The Calls page can be filtered by result, time, name and number. **Export** on either page gives a CSV file of what the filters show.

## Limits

You set these on **Platform → Prices** for everyone, or on a customer's page for one account:

| Limit | Now |
|---|---|
| Calls at the same time | {{max_concurrent}} |
| New calls a minute | {{calls_per_minute}} |
| Calls a day for each campaign | {{daily_limit}} |
| Tries for each person | {{max_attempts}} |
| Wait before trying again | {{retry_minutes}} minutes, longer after each try |

The server has its own ceiling that these can never pass: {{ceiling_concurrent}} calls at once and {{ceiling_per_minute}} a minute for each workspace.

## When a campaign seems stuck

The campaign's page says why it is waiting, for example *Your credit is used up*, with a button to fix it. It goes on by itself once that is fixed.
