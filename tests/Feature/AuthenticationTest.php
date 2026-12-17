<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_guests_can_view_authentication_forms(): void
    {
        $this->get('/login')->assertOk()->assertSee('Welcome');
        $this->get('/register')->assertOk()->assertSee('Join the');
    }

    public function test_a_user_can_register_and_is_logged_in(): void
    {
        $this->post('/register', [
            'name' => 'Alex',
            'email' => 'Alex@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect('/');

        $user = User::where('email', 'alex@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('password123', $user->password));
        $this->assertAuthenticatedAs($user);
        $this->get('/')->assertSee('HI, Alex')->assertSee('LOG OUT');
    }

    public function test_registration_rejects_duplicate_email_and_invalid_password(): void
    {
        User::factory()->create(['email' => 'alex@example.com']);

        $this->post('/register', [
            'name' => 'Alex',
            'email' => 'ALEX@example.com',
            'password' => 'short',
            'password_confirmation' => 'different',
        ])->assertSessionHasErrors(['email', 'password']);

        $this->assertGuest();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_user_can_log_in_and_log_out(): void
    {
        $user = User::factory()->create(['email' => 'alex@example.com', 'password' => 'password123']);

        $this->post('/login', ['email' => 'ALEX@example.com', 'password' => 'password123'])
            ->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->get('/login')->assertRedirect('/');
        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_invalid_credentials_are_rejected_and_login_attempts_are_limited(): void
    {
        User::factory()->create(['email' => 'alex@example.com', 'password' => 'password123']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'alex@example.com', 'password' => 'incorrect'])
                ->assertSessionHasErrors(['email' => 'The email or password is incorrect.']);
        }

        $this->post('/login', ['email' => 'alex@example.com', 'password' => 'password123'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
