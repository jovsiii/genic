<?php

namespace Tests\Feature;

use App\FirebaseDatabase;
use App\Mail\EmailVerificationCode;
use App\Models\User;
use App\ProductCatalog;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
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
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake([
            'https://identitytoolkit.googleapis.com/v1/accounts:signUp*' => Http::response([
                'localId' => 'firebase-123',
                'email' => 'alex@example.com',
                'idToken' => 'signup-id-token',
            ]),
        ]);
        $codePath = 'email_verification_codes/'.hash('sha256', 'firebase-123');
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('getWithEtag')->once()->with($codePath)->andReturn([null, 'etag']);
        $database->shouldReceive('put')->once()->with($codePath, Mockery::type('array'), 'etag')->andReturn(true);
        $this->app->instance(FirebaseDatabase::class, $database);
        $oldUser = User::factory()->create(['email' => 'alex@example.com']);

        $this->post('/register', [
            'name' => 'Alex',
            'email' => 'Alex@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'firebase_uid' => 'attacker-controlled',
        ])->assertRedirect(route('verification.code.show'))
            ->assertSessionHas('status', 'We sent a six-digit verification code to alex@example.com. Enter it below to activate your account.');

        $user = User::where('firebase_uid', 'firebase-123')->firstOrFail();
        $this->assertNotSame($oldUser->id, $user->id);
        $this->assertSame('alex@example.com', $user->email);
        $this->assertFalse(Hash::check('password123', $user->password));
        $this->assertGuest();
        Mail::assertSent(EmailVerificationCode::class, fn (EmailVerificationCode $mail): bool => $mail->hasTo('alex@example.com')
            && $mail->name === 'Alex'
            && preg_match('/\A[0-9]{6}\z/', $mail->code) === 1);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'accounts:signUp')
            && $request['email'] === 'alex@example.com'
            && $request['password'] === 'password123'
            && $request['displayName'] === 'Alex');
        Http::assertSentCount(1);
    }

    public function test_a_user_can_verify_the_registration_code_and_sign_in(): void
    {
        config(['services.firebase.api_key' => 'test-key']);
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake([
            'https://identitytoolkit.googleapis.com/v1/accounts:signUp*' => Http::response([
                'localId' => 'firebase-123',
                'email' => 'alex@example.com',
                'idToken' => 'signup-id-token',
            ]),
        ]);
        $codePath = 'email_verification_codes/'.hash('sha256', 'firebase-123');
        $record = null;
        $version = 0;
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('getWithEtag')->with($codePath)->andReturnUsing(
            function () use (&$record, &$version): array {
                return [$record, (string) $version];
            },
        );
        $database->shouldReceive('put')->with($codePath, Mockery::type('array'), Mockery::type('string'))
            ->andReturnUsing(function (string $path, array $value, string $etag) use (&$record, &$version, $codePath): bool {
                if ($path !== $codePath || $etag !== (string) $version) {
                    return false;
                }

                $record = $value;
                $version++;

                return true;
            });
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->post('/register', [
            'name' => 'Alex',
            'email' => 'alex@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('verification.code.show'));

        $mail = Mail::sent(EmailVerificationCode::class)->first();
        $this->assertNotNull($mail);
        $this->post(route('verification.code.verify'), ['code' => $mail->code])
            ->assertRedirect('/');

        $this->assertAuthenticatedAs(User::where('firebase_uid', 'firebase-123')->firstOrFail());
        $this->assertSame([
            'email' => 'alex@example.com',
            'verified_at' => now()->timestamp,
        ], $record);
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

    public function test_registration_reports_an_invalid_firebase_web_api_key(): void
    {
        config(['services.firebase.api_key' => 'test-key']);
        Http::preventStrayRequests();
        Http::fake([
            'https://identitytoolkit.googleapis.com/v1/accounts:signUp*' => Http::response([
                'error' => ['message' => 'API key not valid. Please pass a valid API key.'],
            ], 400),
        ]);

        $this->post('/register', [
            'name' => 'Alex',
            'email' => 'alex@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertSessionHasErrors([
            'email' => 'The Firebase Web API key is invalid. Use the apiKey value from this Firebase project.',
        ]);

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_reports_when_email_password_authentication_is_disabled(): void
    {
        config(['services.firebase.api_key' => 'test-key']);
        Http::preventStrayRequests();
        Http::fake([
            'https://identitytoolkit.googleapis.com/v1/accounts:signUp*' => Http::response([
                'error' => ['message' => 'OPERATION_NOT_ALLOWED'],
            ], 400),
        ]);

        $this->post('/register', [
            'name' => 'Alex',
            'email' => 'alex@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertSessionHasErrors([
            'email' => 'Email/password sign-in is disabled in Firebase. Enable Email/Password under Authentication sign-in providers.',
        ]);

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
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
        Mail::fake();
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
        ]);
        $codePath = 'email_verification_codes/'.hash('sha256', 'firebase-123');
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->once()->with($codePath)->andReturnNull();
        $database->shouldReceive('getWithEtag')->once()->with($codePath)->andReturn([null, 'etag']);
        $database->shouldReceive('put')->once()->with($codePath, Mockery::type('array'), 'etag')->andReturn(true);
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->post('/login', ['email' => 'alex@example.com', 'password' => 'password123'])
            ->assertRedirect(route('verification.code.show'))
            ->assertSessionHas('status', 'We sent a six-digit verification code to alex@example.com. Enter it below to activate your account.');

        $this->assertGuest();
        $this->assertDatabaseHas('users', ['firebase_uid' => 'firebase-123']);
        Mail::assertSent(EmailVerificationCode::class);
        Http::assertSentCount(2);
    }

    public function test_verification_rejects_a_code_that_is_not_six_digits(): void
    {
        $this->withSession(['pending_email_verification' => [
            'uid' => 'firebase-123',
            'email' => 'alex@example.com',
            'name' => 'Alex',
        ]])->post(route('verification.code.verify'), ['code' => '123'])
            ->assertSessionHasErrors(['code' => 'The code field must be 6 digits.']);

        $this->assertGuest();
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
