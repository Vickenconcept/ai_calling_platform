# Going live

The checks at the top of this page look at this server right now. Get them all green first.

## Once, on the new server

1. Set `.env`: `APP_ENV=production`, `APP_DEBUG=false`, your `https://` address, MySQL or PostgreSQL, a real mail service, and your service keys.
2. Behind Cloudflare or a load balancer, set `TRUSTED_PROXIES`. Without it, all visitors share one sign-in limit.
3. Install and prepare:

```
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan optimize
```

4. Start the scheduler and Horizon (see *Background work*).
5. Set the addresses the services report to:

| Service | Address |
|---|---|
| Paystack | `{{app_url}}/webhooks/payments/paystack` |
| Africa's Talking (voice callback) | `{{webhook_url}}/webhooks/africastalking/voice` |
| ElevenLabs (post-call webhook) | `{{webhook_url}}/webhooks/voice/elevenlabs` |
| Retell AI | Set by the app for each agent and number |

6. Set up a daily database backup, and try restoring it once.

## Every time you update the app

```
php artisan down
git pull
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan optimize
php artisan horizon:terminate
php artisan up
```

Back up the database before `migrate`.

## Test these for real, once

- [ ] Sign up with a new email and get the confirmation mail
- [ ] A call to a Nigerian number and one to a US number
- [ ] Ring back the number that called you
- [ ] One small Paystack payment, and the credit shows at the top
- [ ] A customer buys a US number, and the next US call uses it
- [ ] Platform → Errors is empty afterwards
