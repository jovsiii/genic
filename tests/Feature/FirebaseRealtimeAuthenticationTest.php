<?php

namespace Tests\Feature;

use App\FirebaseDatabase;
use App\FirebaseUserProvider;
use App\Mail\EmailVerificationCode;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Tests\TestCase;

class FirebaseRealtimeAuthenticationTest extends TestCase
{
    public function test_registration_stores_firebase_profile_and_sends_a_code_without_authentication(): void
    {
        config(['auth.providers.users.driver' => 'firebase', 'services.firebase.api_key' => 'test-key']);
        Event::fake([Registered::class]);
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake([
            'https://identitytoolkit.googleapis.com/v1/accounts:signUp*' => Http::response([
                'localId' => 'uid-123', 'email' => 'alex@example.com', 'idToken' => 'signup-id-token',
            ]),
        ]);
        $profile = [
            'id' => 'uid-123', 'firebase_uid' => 'uid-123',
            'name' => 'Alex', 'email' => 'alex@example.com',
        ];
        $path = 'users/'.hash('sha256', 'uid-123');
        $codePath = 'email_verification_codes/'.hash('sha256', 'uid-123');
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('getWithEtag')->once()->with($path)->andReturn([null, 'profile-etag']);
        $database->shouldReceive('put')->once()->with($path, $profile, 'profile-etag')->andReturn(true);
        $database->shouldReceive('getWithEtag')->once()->with($codePath)->andReturn([null, 'code-etag']);
        $database->shouldReceive('put')->once()->with($codePath, Mockery::type('array'), 'code-etag')->andReturn(true);
        $this->app->instance(FirebaseDatabase::class, $database);

        $this->post('/register', [
            'name' => 'Alex', 'email' => 'alex@example.com',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertRedirect(route('verification.code.show'))
            ->assertSessionHas('status', 'We sent a six-digit verification code to alex@example.com. Enter it below to activate your account.');

        $this->assertGuest();
        Event::assertDispatched(Registered::class);
        Mail::assertSent(EmailVerificationCode::class);
        Http::assertSentCount(1);
    }

    public function test_unknown_firebase_profile_does_not_authenticate_an_existing_session(): void
    {
        config(['auth.providers.users.driver' => 'firebase']);
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->once()->with('users/'.hash('sha256', 'missing'))->andReturnNull();
        $this->app->instance(FirebaseDatabase::class, $database);

        $provider = $this->app->make(FirebaseUserProvider::class);

        $this->assertNull($provider->retrieveById('missing'));
    }

    public function test_existing_firebase_profile_is_not_overwritten_on_registration_race(): void
    {
        $path = 'users/'.hash('sha256', 'uid-123');
        $profile = [
            'id' => 'uid-123', 'firebase_uid' => 'uid-123',
            'name' => 'Original', 'email' => 'alex@example.com',
        ];
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('getWithEtag')->twice()->with($path)
            ->andReturn([null, 'first'], [$profile, 'second']);
        $database->shouldReceive('put')->once()->andReturn(false);
        $provider = new FirebaseUserProvider($database);

        $user = $provider->findOrCreate([
            'uid' => 'uid-123', 'email' => 'alex@example.com', 'name' => null,
        ], 'Replacement');

        $this->assertSame('Original', $user->name);
    }

    public function test_remember_token_is_required_for_remembered_login(): void
    {
        $path = 'users/'.hash('sha256', 'uid-123');
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->twice()->with($path)->andReturn([
            'id' => 'uid-123', 'firebase_uid' => 'uid-123',
            'name' => 'Alex', 'email' => 'alex@example.com', 'remember_token' => 'correct',
        ]);
        $provider = new FirebaseUserProvider($database);

        $this->assertNull($provider->retrieveByToken('uid-123', 'wrong'));
        $this->assertNotNull($provider->retrieveByToken('uid-123', 'correct'));
    }
}
