<?php

namespace Tests\Feature;

use App\FirebaseDatabase;
use App\ProductCatalog;
use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Session;
use Mockery;
use Tests\TestCase;

class FirebaseCacheStoreTest extends TestCase
{
    public function test_cache_retries_conflicts_and_respects_expiration(): void
    {
        $this->freezeTime();
        $this->useFakeDatabaseWithOneConflict();
        $cache = Cache::store('firebase');

        $this->assertTrue($cache->add('attempts', 0, 60));
        $this->assertFalse($cache->add('attempts', 9, 60));
        $this->assertSame(1, $cache->increment('attempts'));
        $this->travel(61)->seconds();
        $this->assertNull($cache->get('attempts'));
        $this->assertTrue($cache->add('attempts', 3, 60));
        $this->assertSame(3, $cache->get('attempts'));
    }

    public function test_firebase_store_supports_rate_limiting_and_session_persistence(): void
    {
        $this->useFakeDatabaseWithOneConflict();
        config(['session.driver' => 'firebase', 'session.encrypt' => true]);
        $cache = Cache::store('firebase');
        $limiter = new RateLimiter($cache);
        $session = Session::driver('firebase');

        $this->assertSame(1, $limiter->hit('login', 60));
        $this->assertSame(2, $limiter->hit('login', 60));
        $this->assertTrue($limiter->tooManyAttempts('login', 2));
        $session->start();
        $session->put('user_id', 'uid-123');
        $session->save();
        $session->flush();
        $session->start();
        $this->assertSame('uid-123', $session->get('user_id'));
    }

    public function test_registration_and_login_use_firebase_users_and_sessions(): void
    {
        $this->useFakeDatabaseWithOneConflict();
        config([
            'auth.providers.users.driver' => 'firebase',
            'cache.default' => 'firebase',
            'session.driver' => 'firebase',
            'session.encrypt' => true,
            'services.firebase.api_key' => 'test-key',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'https://identitytoolkit.googleapis.com/v1/accounts:signUp*' => Http::response([
                'localId' => 'uid-123', 'email' => 'alex@example.com', 'idToken' => 'signup-id-token',
            ]),
            'https://identitytoolkit.googleapis.com/v1/accounts:sendOobCode*' => Http::response([
                'email' => 'alex@example.com',
            ]),
            'https://identitytoolkit.googleapis.com/v1/accounts:signInWithPassword*' => Http::response([
                'localId' => 'uid-123', 'email' => 'alex@example.com', 'idToken' => 'signin-id-token',
            ]),
            'https://identitytoolkit.googleapis.com/v1/accounts:lookup*' => Http::response([
                'users' => [['emailVerified' => true]],
            ]),
        ]);

        $this->post('/register', [
            'name' => 'Alex', 'email' => 'alex@example.com',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertRedirect('/login');
        $this->assertGuest();

        $response = $this->post('/login', [
            'email' => 'alex@example.com',
            'password' => 'password123',
        ])->assertRedirect('/');
        $this->assertAuthenticated();
        $cookie = $response->getCookie(config('session.cookie'))->getValue();
        Auth::forgetGuards();
        Session::forgetDrivers();
        $catalog = Mockery::mock(ProductCatalog::class);
        $catalog->shouldReceive('categories')->once()->andReturn(ProductCatalog::CATEGORIES);
        $catalog->shouldReceive('all')->once()->andReturn([]);
        $this->app->instance(ProductCatalog::class, $catalog);
        $this->withCookie(config('session.cookie'), $cookie)
            ->get('/')->assertOk()->assertSee('HI, Alex');
        $this->post('/logout')->assertRedirect('/');
        Auth::forgetGuards();
        $this->assertGuest();
        Http::assertSentCount(4);
    }

    private function useFakeDatabaseWithOneConflict(): void
    {
        $data = [];
        $versions = [];
        $conflict = true;
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->andReturnUsing(
            function (string $path) use (&$data) {
                return $data[$path] ?? null;
            },
        );
        $database->shouldReceive('getWithEtag')->andReturnUsing(
            function (string $path) use (&$data, &$versions) {
                return [$data[$path] ?? null, (string) ($versions[$path] ?? 0)];
            },
        );
        $database->shouldReceive('put')->andReturnUsing(
            function (string $path, mixed $value, ?string $etag = null) use (&$data, &$versions, &$conflict): bool {
                if ($etag !== null && $conflict) {
                    $conflict = false;
                    $versions[$path] = ($versions[$path] ?? 0) + 1;

                    return false;
                }
                if ($etag !== null && $etag !== (string) ($versions[$path] ?? 0)) {
                    return false;
                }
                $data[$path] = $value;
                $versions[$path] = ($versions[$path] ?? 0) + 1;

                return true;
            },
        );
        $database->shouldReceive('delete')->andReturnUsing(
            function (string $path) use (&$data): void {
                unset($data[$path]);
            },
        );
        $this->app->instance(FirebaseDatabase::class, $database);
    }
}
