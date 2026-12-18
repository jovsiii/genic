<?php

namespace App\Providers;

use App\FirebaseCacheStore;
use App\FirebaseDatabase;
use App\FirebaseServiceAccount;
use App\FirebaseUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Session\CacheBasedSessionHandler;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(FirebaseServiceAccount::class);
        $this->app->singleton(FirebaseDatabase::class);
        $this->app->singleton(FirebaseUserProvider::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Cache::extend('firebase', fn ($app) => Cache::repository(new FirebaseCacheStore($app->make(FirebaseDatabase::class))));
        Session::extend('firebase', fn ($app) => new CacheBasedSessionHandler(
            clone $app['cache']->store('firebase'),
            $app['config']['session.lifetime'],
        ));
        Auth::provider('firebase', fn ($app) => $app->make(FirebaseUserProvider::class));
        Gate::define('manage-seller-orders', function (Authenticatable $user): bool {
            $sellerUid = config('services.firebase.seller_uid');
            $uid = $user->getAuthIdentifier();

            return config('auth.providers.users.driver') === 'firebase'
                && is_string($sellerUid) && $sellerUid !== ''
                && is_string($uid) && hash_equals($sellerUid, $uid);
        });

        if ($this->app->isProduction()) {
            URL::forceHttps();
        }
    }
}
