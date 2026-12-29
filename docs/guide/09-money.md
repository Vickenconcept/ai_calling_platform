# Money

## Credit

Customers pay first and use it up. Credit is kept in US dollars and shown at the top of every page.

```flow
Customer pays -> Paystack confirms -> Credit added -> Calls use it up
```

- A call costs **{{price}} a minute**. Every started minute counts as a full one.
- One dollar costs the customer **₦{{ngn}}**. Update this on **Platform → Prices** when the rate moves, or you lose money on each payment.
- Credit is added only when Paystack itself says the money arrived, and only once.
- If the customer closes the page and Paystack's message is lost, the app asks Paystack every hour for a day.

## What costs what

| | Free trial | After it |
|---|---|---|
| Campaign call | Free minutes | {{price}} a minute |
| Test call | Free minutes | {{price}} a minute |
| Incoming call answered by the agent | Free minutes | {{price}} a minute |
| Own number | Credit needed | From {{number_fee}} a month |

## Protection against losing money

- No credit, no calls. There is no setting to switch this off.
- Calls already going hold a minute each, so a small balance cannot start many calls at once.
- When little is left, each call gets a shorter time limit.
- A balance can still go slightly under zero: a call may run to the end of its last minute, and an incoming call has no shorter limit. The next payment covers it.
- If billing a call fails, it is tried for about two days and shown on the Errors page.

**Your own workspaces are free.** A workspace owned by an admin needs no credit, because you pay the services directly.

## Corrections

On the customer's page, type an amount to add credit. Put a minus in front to take credit back. Paystack refunds are made in Paystack; take the credit back here as well.

## Check your price

The app cannot know what the services will charge you next month. Compare your bills from the voice service and the carrier with **{{price}} a minute**, for each country you call. Some countries cost far more than others, and the app charges the same for all.
