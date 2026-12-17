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

## Firebase authentication

Enable the Email/Password sign-in provider in Firebase Authentication and set `FIREBASE_WEB_API_KEY` to the project's Web API key in `.env`. Run `php artisan migrate` before using the login and registration pages. Firebase handles passwords; Laravel stores a separate local user record and session. No Firebase SDK installation is required.

Existing Laravel-only accounts are not linked to Firebase accounts, even if their email addresses match, and existing Laravel-only sessions are signed out. A user must create a Firebase account or sign in with an existing Firebase account; old account data remains separate. Switching to another Firebase project requires a deliberate account migration because user IDs are project-specific.

Laravel sessions are independent of Firebase after login. Disabling a Firebase user blocks future logins but does not revoke existing Laravel sessions or remember-me cookies. Password reset and email verification are not implemented. Rolling back the Firebase migration requires resolving any duplicate local email addresses first.

## Vercel deployment

The Vercel container configuration runs Laravel rather than the Vite asset build. Configure a stable production `APP_KEY`, `APP_URL`, `FIREBASE_WEB_API_KEY`, and a persistent external MySQL or PostgreSQL database in Vercel. Use shared database-backed sessions and cache (`SESSION_DRIVER=database`, `CACHE_STORE=database`) and run `php artisan migrate --force` as a separate release step with access to that database before serving the new code. Never commit production credentials.

Run the feature tests with `php artisan test`.
