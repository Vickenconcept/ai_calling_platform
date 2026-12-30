# Money

## Plans

Make monthly plans on **Platform → Plans**. Each one has a price, the call credit it gives every month, and what it allows: agents, calls at once, calls a day and a number of their own.

You only need a name and a price. Left alone, the credit equals the price, and the minute price and call limits follow **Platform → Prices**. Open **Change what is included** to set your own.

```flow
Customer picks a plan -> Pays the first month -> Credit is added -> Renews every month
```

- **Until a plan is on offer, nothing changes:** customers buy credit as they need it. After that, a customer without a plan must choose one before buying extra credit.
- **When plan credit runs out**, they add extra credit. Extra credit never ends with the month.
- **Unused plan credit** goes when the month ends, unless you switched on keeping it for that plan.
- **Paid by card**, a plan renews by itself, and the customer gets an email 3 days before. **Paid by transfer**, it cannot; they get an email to pay again.
- **If a payment fails**, the plan works 3 more days and the card is tried once a day. Then the plan ends. Agents, contacts and extra credit stay.
- **Moving up** is paid at once, starts a new month and keeps leftover credit. **Moving down** waits for the end of the month.
- **Changing a plan's price or credit** is for new customers only. Those already on it keep what they agreed to.
- A customer who paid you another way: open them under **Customers** and give them a month of a plan.

Check each plan before you offer it: its credit should cost you less in calls than the customer pays.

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
