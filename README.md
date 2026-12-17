# GENIC

A responsive Laravel menswear storefront concept with sample T-shirts, longsleeves, jackets, jorts, shorts, and cargo shorts, separated by collection filters. Some sample products use image placeholders.

## Run locally

Requires PHP 8.3 or newer and Composer.

```bash
composer install
```

Copy `.env.example` to `.env`, then run:

```bash
php artisan key:generate
php artisan migrate
php artisan serve
```

Open the address printed by Artisan. Product names and imagery are sample content; checkout, payments, inventory, and order management are not implemented. Images and fonts load from external providers.

Visitors can register, log in, and log out. Accounts are stored in the configured database. Password reset and email verification are not implemented.

## Vercel deployment

The Vercel container configuration runs Laravel rather than the Vite asset build. Configure a stable production `APP_KEY`, `APP_URL`, and a persistent external MySQL or PostgreSQL database in Vercel. Use shared database-backed sessions and cache (`SESSION_DRIVER=database`, `CACHE_STORE=database`) and run `php artisan migrate --force` as a separate release step with access to that database. Never commit production credentials. The Firebase project is not yet integrated with authentication.

Run the feature tests with `php artisan test`.
