# AI Calling Platform

Standalone, multi-tenant AI calling product (Laravel 13, Inertia 3, Vue 3 + TypeScript, Tailwind 4).
See `docs/architecture.md` for the design and `docs/regional-voices.md` for the regional voice plan.

```
composer install && cp .env.example .env && php artisan key:generate
php artisan migrate && npm install && npm run build
php artisan test
```

Providers default to the sandbox (`fake`): no real call is placed and no money is spent until you
deliberately configure Retell and a carrier in your private `.env`. Laravel Boost is installed
(`php artisan boost:mcp`, `.mcp.json`, `CLAUDE.md`).
