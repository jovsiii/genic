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

## Seller orders

Set `FIREBASE_SELLER_UID` to the store owner's Firebase Authentication UID and use the Firebase user provider to enable the owner-only seller orders page. Find the UID in Firebase Authentication; do not use an email address. Other accounts cannot access the page. Customer checkout is not implemented, so the page remains empty until an ordering flow is added.

The seller page reads Realtime Database `orders/{order_id}` records containing `customer_name` (string), `items` (list of objects with `name` and positive integer `quantity`), and `status` (`pending`, `accepted`, or `rejected`). Order IDs must contain only letters, numbers, underscores, or hyphens. The owner can accept or reject a pending order once; updates use conditional writes to prevent conflicting decisions.

## Seller item pictures

The seller can upload a JPG, PNG, or WebP picture up to 2 MB, or provide an HTTPS image URL. To enable uploads, set `CLOUDINARY_CLOUD_NAME`, `CLOUDINARY_API_KEY`, and `CLOUDINARY_API_SECRET` using the Cloudinary account's API credentials. Keep the API secret server-side and never commit it. Configure PHP's `upload_max_filesize` and `post_max_size` to permit 2 MB uploads.

Products are saved in Realtime Database and new pictures in Cloudinary, where they are publicly accessible. If saving a product fails after its picture was uploaded, the application logs the picture ID for possible cleanup; check whether the product was saved before deleting the corresponding Cloudinary `product-images/{id}` asset.

Existing product pictures stored in Firebase remain available through the application image route. For those pictures, keep `FIREBASE_STORAGE_BUCKET` set to the bucket name (without `gs://`) and grant the Firebase service account `storage.objects.get` permission on that bucket.

## Vercel deployment

The Vercel container configuration runs Laravel rather than the Vite asset build. Configure a stable production `APP_KEY`, `APP_URL`, the Firebase and Cloudinary settings above, and the service-account JSON and Cloudinary API secret as sensitive environment variables in Vercel. A local file path is not available in the deployed container. Never commit production credentials. Deploy configuration and code together; the Firebase-backed mode does not require SQL migrations.

Run the feature tests with `php artisan test`.
