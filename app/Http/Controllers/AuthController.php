<?php

namespace App\Http\Controllers;

use App\FirebaseAuthentication;
use App\FirebaseUserProvider;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function __construct(private FirebaseUserProvider $firebaseUsers) {}

    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function showRegister(): View
    {
        return view('auth.register');
    }

    public function login(Request $request, FirebaseAuthentication $firebase): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $credentials['email'] = Str::lower($credentials['email']);
        $key = Str::transliterate($credentials['email'].'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'email' => 'Too many login attempts. Please try again in '.RateLimiter::availableIn($key).' seconds.',
            ]);
        }

        try {
            $identity = $firebase->authenticate($credentials['email'], $credentials['password']);
        } catch (ValidationException $exception) {
            RateLimiter::hit($key, 60);

            throw $exception;
        }

        RateLimiter::clear($key);
        $user = $this->findOrCreateFirebaseUser($identity, $identity['name'] ?? $identity['email']);
        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect()->intended(route('home'));
    }

    public function register(Request $request, FirebaseAuthentication $firebase): RedirectResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower($request->input('email'))]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);

        $identity = $firebase->authenticate(
            $data['email'],
            $data['password'],
            register: true,
            displayName: $data['name'],
        );
        $this->findOrCreateFirebaseUser($identity, $data['name']);

        return redirect()->route('login')->with(
            'status',
            'We sent a verification link to '.$identity['email'].'. Verify your email before logging in.',
        );
    }

    /**
     * @param  array{uid: string, email: string, name: string|null}  $identity
     */
    private function findOrCreateFirebaseUser(array $identity, string $name): Authenticatable
    {
        if (config('auth.providers.users.driver') === 'firebase') {
            return $this->firebaseUsers->findOrCreate($identity, $name);
        }

        $user = User::firstOrCreate(
            ['firebase_uid' => $identity['uid']],
            [
                'name' => $name,
                'email' => $identity['email'],
                'password' => Str::random(64),
            ],
        );

        if ($user->wasRecentlyCreated) {
            event(new Registered($user));
        }

        return $user;
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
