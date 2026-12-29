# Background work

Much of the app runs behind the scenes. Two things must always be running on the server:

1. **The scheduler**, started every minute by the server:

```
* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
```

2. **The queue worker**, kept alive by Supervisor or your host:

```
php artisan queue:work --tries=3 --timeout=240 --queue=calling-voice,calling-webhooks,calling-campaigns,calling-telephony,calling-billing,calling-notifications,calling-analysis,default
```

If either stops, pages still open, but campaigns do not call, calls are not billed and emails are not sent. The Errors page warns you within 5 minutes.

## What runs when

| When | What |
|---|---|
| Every minute | Campaigns start calls; finished calls are billed and passed on to be read |
| Every 5 minutes | Number orders waiting for documents are checked |
| Every hour | Monthly number prices, switching answering on or off, unfinished payments, reminders, weekly reports |
| Every day | Old team invitations are removed |

## Growing

Start with one worker. When calls start late, run more copies of the same command: they never do the same work twice. With a lot of traffic, give `calling-voice` and `calling-webhooks` their own workers.
