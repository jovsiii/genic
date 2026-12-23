<?php

namespace Tests\Feature;

use App\Models\User;
use App\ProductCatalog;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_guests_can_view_authentication_forms(): void
    {
        $this->withSession(['status' => 'Check your email to verify your account.'])
            ->get('/login')->assertOk()->assertSee('Welcome')
            ->assertSee('Check your email to verify your account.');
        $this->get('/register')->assertOk()->assertSee('Join the');
    }

    public function test_a_user_can_register_with_firebase_and_must_verify_before_signing_in(): void
    {
        config(['services.firebase.api_key' => 'test-key']);
        Http::preventStrayRequests();
        Http::fake([
            'https://identitytoolkit.googleapis.com/v1/accounts:signUp*' => Http::response([
                'localId' => 'firebase-123',
                'email' => 'alex@example.com',
                'idToken' => 'signup-id-token',
            ]),
            'https://identitytoolkit.googleapis.com/v1/accounts:sendOobCode*' => Http::response([
                'email' => 'alex@example.com',
            ]),
        ]);
        $oldUser = User::factory()->create(['email' => 'alex@example.com']);

        $this->post('/register', [
            'name' => 'Alex',
            'email' => 'Alex@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'firebase_uid' => 'attacker-controlled',
        ])->assertRedirect('/login')
            ->assertSessionHas('status', 'We sent a verification link to alex@example.com. Verify your email before logging in.');

        $user = User::where('firebase_uid', 'firebase-123')->firstOrFail();
        $this->assertNotSame($oldUser->id, $user->id);
        $this->assertSame('alex@example.com', $user->email);
        $this->assertFalse(Hash::check('password123', $user->password));
        $this->assertGuest();
        Http::assertSent(fn ($request) => str_contains($request->url(), 'accounts:signUp')
            && $request['email'] === 'alex@example.com'
            && $request['password'] === 'password123'
            && $request['displayName'] === 'Alex');
        Http::assertSent(fn ($request) => str_contains($request->url(), 'accounts:sendOobCode')
            && $request['requestType'] === 'VERIFY_EMAIL'
            && $request['email'] === 'alex@example.com'
            && $request['idToken'] === 'signup-id-token');
    }

    public function test_storefront_greeting_uses_username_when_profile_name_is_email(): void
    {
        $email = 'jovan.conde3@gmail.com';
        $user = User::factory()->create([
            'name' => $email,
            'email' => 'different-address@example.com',
            'firebase_uid' => 'firebase-username',
        ]);
        $this->mockEmptyProductCatalog();

        $this->actingAs($user)->get('/')
            ->assertOk()
            ->assertSee('HI, jovan.conde3')
            ->assertDontSee('HI, '.$email);
    }

    public function test_registration_rejects_duplicate_email_and_invalid_password(): void
    {
        config(['services.firebase.api_key' => 'test-key']);
        Http::preventStrayRequests();
        Http::fake([
            'https://identitytoolkit.googleapis.com/v1/accounts:signUp*' => Http::response([
                'error' => ['message' => 'EMAIL_EXISTS'],
            ], 400),
        ]);

        $this->post('/register', [
            'name' => 'Alex',
            'email' => 'ALEX@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertSessionHasErrors(['email' => 'An account with this email already exists.']);

        $this->post('/register', [
            'name' => 'Alex',
            'email' => 'alex@example.com',
            'password' => 'short',
            'password_confirmation' => 'different',
        ])->assertSessionHasErrors(['password']);

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
        Http::assertSentCount(1);
    }

    public function test_user_can_log_in_and_log_out(): void
    {
        config(['services.firebase.api_key' => 'test-key']);
        Http::preventStrayRequests();
        Http::fake([
            'https://identitytoolkit.googleapis.com/v1/accounts:signInWithPassword*' => Http::response([
                'localId' => 'firebase-123',
                'email' => 'alex@example.com',
                'idToken' => 'signin-id-token',
            ]),
            'https://identitytoolkit.googleapis.com/v1/accounts:lookup*' => Http::response([
                'users' => [['emailVerified' => true]],
            ]),
        ]);
        $user = User::factory()->create(['email' => 'alex@example.com', 'firebase_uid' => 'firebase-123']);

        $this->post('/login', ['email' => 'ALEX@example.com', 'password' => 'password123'])
            ->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->get('/login')->assertRedirect('/');
        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
        Http::assertSentCount(2);
    }

    public function test_unverified_user_receives_another_verification_email_and_cannot_log_in(): void
    {
        config(['services.firebase.api_key' => 'test-key']);
        Http::preventStrayRequests();
        Http::fake([
            'https://identitytoolkit.googleapis.com/v1/accounts:signInWithPassword*' => Http::response([
                'localId' => 'firebase-123',
                'email' => 'alex@example.com',
                'idToken' => 'signin-id-token',
            ]),
            'https://identitytoolkit.googleapis.com/v1/accounts:lookup*' => Http::response([
                'users' => [['emailVerified' => false]],
            ]),
            'https://identitytoolkit.googleapis.com/v1/accounts:sendOobCode*' => Http::response([
                'email' => 'alex@example.com',
            ]),
        ]);

        $this->post('/login', ['email' => 'alex@example.com', 'password' => 'password123'])
            ->assertSessionHasErrors([
                'email' => 'Please verify your email before logging in. We sent a new verification link; check your inbox and spam folder.',
            ]);

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
        Http::assertSentCount(3);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'accounts:sendOobCode')
            && $request['requestType'] === 'VERIFY_EMAIL'
            && $request['email'] === 'alex@example.com'
            && $request['idToken'] === 'signin-id-token');
    }

    public function test_invalid_credentials_are_rejected_and_login_attempts_are_limited(): void
    {
        config(['services.firebase.api_key' => 'test-key']);
        Http::preventStrayRequests();
        Http::fake([
            'https://identitytoolkit.googleapis.com/v1/accounts:signInWithPassword*' => Http::response([
                'error' => ['message' => 'INVALID_LOGIN_CREDENTIALS'],
            ], 400),
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'alex@example.com', 'password' => 'incorrect'])
                ->assertSessionHasErrors(['email' => 'The email or password is incorrect.']);
        }

        $this->post('/login', ['email' => 'alex@example.com', 'password' => 'password123'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        Http::assertSentCount(5);
    }

    public function test_firebase_login_creates_a_separate_local_account_for_existing_firebase_users(): void
    {
        config(['services.firebase.api_key' => 'test-key']);
        Http::preventStrayRequests();
        Http::fake([
            'https://identitytoolkit.googleapis.com/v1/accounts:signInWithPassword*' => Http::response([
                'localId' => 'firebase-existing',
                'email' => 'alex@example.com',
                'displayName' => 'Firebase Alex',
                'idToken' => 'signin-id-token',
            ]),
            'https://identitytoolkit.googleapis.com/v1/accounts:lookup*' => Http::response([
                'users' => [['emailVerified' => true]],
            ]),
        ]);
        $oldUser = User::factory()->create(['email' => 'alex@example.com']);

        $this->post('/login', ['email' => 'alex@example.com', 'password' => 'password123'])
            ->assertRedirect('/');

        $user = User::where('firebase_uid', 'firebase-existing')->firstOrFail();
        $this->assertNotSame($oldUser->id, $user->id);
        $this->assertSame('Firebase Alex', $user->name);
        $this->assertAuthenticatedAs($user);
        Http::assertSentCount(2);
    }

    public function test_invalid_firebase_response_does_not_log_in_a_user(): void
    {
        config(['services.firebase.api_key' => 'test-key']);
        Http::preventStrayRequests();
        Http::fake([
            'https://identitytoolkit.googleapis.com/v1/accounts:signInWithPassword*' => Http::response([
                'localId' => 'firebase-123',
                'email' => 'someone-else@example.com',
            ]),
        ]);

        $this->post('/login', ['email' => 'alex@example.com', 'password' => 'password123'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
        Http::assertSentCount(1);
    }

    public function test_firebase_connection_failure_is_reported_to_the_user(): void
    {
        config(['services.firebase.api_key' => 'test-key']);
        Http::preventStrayRequests();
        Http::fake([
            'https://identitytoolkit.googleapis.com/v1/accounts:signInWithPassword*' => Http::failedConnection(),
        ]);

        $this->post('/login', ['email' => 'alex@example.com', 'password' => 'password123'])
            ->assertSessionHasErrors(['email' => 'Sign in is temporarily unavailable. Please try again later.']);

        $this->assertGuest();
        Http::assertSentCount(1);
    }

    public function test_disabled_firebase_accounts_are_not_logged_in(): void
    {
        config(['services.firebase.api_key' => 'test-key']);
        Http::preventStrayRequests();
        Http::fake([
            'https://identitytoolkit.googleapis.com/v1/accounts:signInWithPassword*' => Http::response([
                'error' => ['message' => 'USER_DISABLED'],
            ], 400),
        ]);

        $this->post('/login', ['email' => 'alex@example.com', 'password' => 'password123'])
            ->assertSessionHasErrors(['email' => 'This account has been disabled.']);

        $this->assertGuest();
        Http::assertSentCount(1);
    }

    public function test_existing_laravel_sessions_are_signed_out(): void
    {
        $user = User::factory()->create(['firebase_uid' => null]);

        $this->mockEmptyProductCatalog();
        $this->actingAs($user)->get('/')
            ->assertOk()
            ->assertSee('LOG IN')
            ->assertDontSee('LOG OUT');

        $this->assertGuest();
    }

    private function mockEmptyProductCatalog(): void
    {
        $catalog = Mockery::mock(ProductCatalog::class);
        $catalog->shouldReceive('categories')->andReturn(ProductCatalog::CATEGORIES);
        $catalog->shouldReceive('all')->andReturn([]);
        $this->app->instance(ProductCatalog::class, $catalog);
    }

    public function test_missing_firebase_configuration_is_reported_to_the_user(): void
    {
        config(['services.firebase.api_key' => null]);
        Http::preventStrayRequests();
        Http::fake();

        $this->post('/login', ['email' => 'alex@example.com', 'password' => 'password123'])
            ->assertSessionHasErrors(['email' => 'Sign in is temporarily unavailable. Please try again later.']);

        $this->assertGuest();
        Http::assertNothingSent();
    }
}
