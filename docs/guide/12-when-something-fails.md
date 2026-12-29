# When something fails

Open **Platform → Errors**. Each entry says:

- which part failed, and the exact message
- whose workspace it was, who was signed in, and what they were doing
- the likely reason and what to do
- how many times it happened, and the latest ones

The same fault is counted, not listed again and again. Press **Fixed** when it is solved. If it comes back, it shows again.

The customer only sees a short, polite message. They never see service names or technical words.

## Common ones

| You see | What to do |
|---|---|
| The service refused our key | Check that service's keys in `.env`, then run `php artisan optimize` |
| Out of money or quota | Top up your account with that service |
| Could not be reached | Wait. It is tried again by itself |
| Left alone for a minute | The service failed 5 times in a row. It is tried again after a minute |
| Background work is not running | See *Background work* |
| Database is behind the code | Run `php artisan migrate --force` |

## If a whole service is down

Go to **Services** and switch to another voice service that has its keys. Agents and most numbers move by themselves. Then watch Errors for a few minutes.
