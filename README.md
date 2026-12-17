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
The migration step applies to the default SQL-backed configuration; it is not required in the Firebase-backed mode described below.

## Firebase authentication

Enable Email/Password in Firebase Authentication and configure `FIREBASE_WEB_API_KEY` and `FIREBASE_DATABASE_URL`. To use Realtime Database for Laravel users, sessions, and rate limits, set `AUTH_USER_PROVIDER=firebase`, `SESSION_DRIVER=firebase`, `SESSION_ENCRYPT=true`, and `CACHE_STORE=firebase`. Set `FIREBASE_SERVICE_ACCOUNT_PATH` to an absolute path outside the repository, or use `FIREBASE_SERVICE_ACCOUNT_JSON` for a server-only secret. Keep Realtime Database security rules locked; the server authenticates using the service account.

Existing SQL accounts and sessions are not migrated to Realtime Database. Firebase users can sign in to create a separate profile; old account data remains in SQL. Switching Firebase projects requires a deliberate account migration because user IDs are project-specific.

Laravel sessions are independent of Firebase after login. Disabling a Firebase user blocks future logins but does not revoke existing Laravel sessions or remember-me cookies. Password reset and email verification are not implemented. Expired Firebase cache and session entries are ignored on access; Realtime Database does not automatically delete entries that are never accessed again.

## Vercel deployment

The Vercel container configuration runs Laravel rather than the Vite asset build. Configure a stable production `APP_KEY`, `APP_URL`, the Firebase settings above, and the service-account JSON as a sensitive environment variable in Vercel. A local file path is not available in the deployed container. Never commit production credentials. Deploy configuration and code together; the Firebase-backed mode does not require SQL migrations.

Run the feature tests with `php artisan test`.
