# Background work

Much of the app runs behind the scenes. Two things must always be running on the server:

1. **The scheduler**, started every minute by the server:

```
* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
```

2. **Horizon**, which runs the queue workers and is kept alive by Supervisor or your host:

```
php artisan horizon
```

Horizon needs Redis, so set `QUEUE_CONNECTION=redis` on the server. In Laravel Forge, install Redis and switch on Horizon for the site; it then stays running by itself. After each deploy, run `php artisan horizon:terminate` so it restarts with the new code.

Open `/horizon` on your site, signed in as an admin, to see waiting, finished and failed jobs.

Horizon does not run on Windows. On your own computer keep `QUEUE_CONNECTION=database`; `composer run dev` starts a worker.

If either stops, pages still open, but campaigns do not call, calls are not billed and emails are not sent. The Errors and Campaigns pages warn you within 5 minutes, and say which of the two stopped.

## What runs when

| When | What |
|---|---|
| Every minute | Campaigns start calls; finished calls are billed and passed on to be read |
| Every 5 minutes | Number orders waiting for documents are checked |
| Every hour | Monthly number prices, switching answering on or off, unfinished payments, reminders, weekly reports |
| Every day | Old team invitations are removed |

## Growing

Horizon adds workers by itself when jobs pile up, up to the limits in `config/horizon.php`. Calls have their own workers, so reports and analysis never delay them. On a bigger server, raise `HORIZON_CALL_PROCESSES` and `HORIZON_BACKGROUND_PROCESSES`.
