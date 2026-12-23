<?php

namespace App\Http\Controllers;

use App\EmailVerificationCodeService;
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

    public function login(
        Request $request,
        FirebaseAuthentication $firebase,
        EmailVerificationCodeService $verificationCodes,
    ): RedirectResponse {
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
        if (! $identity['email_verified'] &&
            ! $verificationCodes->isVerified($identity['uid'], $identity['email'])) {
            return $this->beginEmailVerification(
                $request,
                $identity,
                $identity['name'] ?? $identity['email'],
                $verificationCodes,
            );
        }

        $user = $this->findOrCreateFirebaseUser($identity, $identity['name'] ?? $identity['email']);
        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect()->intended(route('home'));
    }

    public function register(
        Request $request,
        FirebaseAuthentication $firebase,
        EmailVerificationCodeService $verificationCodes,
    ): RedirectResponse {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower($request->input('email'))]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);

        $verificationCodes->assertMailConfigured();
        $identity = $firebase->authenticate(
            $data['email'],
            $data['password'],
            register: true,
            displayName: $data['name'],
        );

        return $this->beginEmailVerification($request, $identity, $data['name'], $verificationCodes);
    }

    /**
     * @param  array{uid: string, email: string, name: string|null, email_verified: bool}  $identity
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

    public function showVerificationCode(Request $request): View|RedirectResponse
    {
        $pending = $this->pendingVerification($request);

        if ($pending === null) {
            return redirect()->route('login');
        }

        return view('auth.verify-email', ['email' => $pending['email']]);
    }

    public function verifyEmailCode(
        Request $request,
        EmailVerificationCodeService $verificationCodes,
    ): RedirectResponse {
        $pending = $this->pendingVerification($request);

        if ($pending === null) {
            return redirect()->route('login');
        }

        $data = $request->validate([
            'code' => ['required', 'digits:6'],
        ]);

        $verificationCodes->verify($pending['uid'], $pending['email'], $data['code']);

        $user = $this->findOrCreateFirebaseUser([
            'uid' => $pending['uid'],
            'email' => $pending['email'],
            'name' => $pending['name'],
            'email_verified' => true,
        ], $pending['name']);
        Auth::login($user);
        $request->session()->forget('pending_email_verification');
        $request->session()->regenerate();

        return redirect()->intended(route('home'));
    }

    public function resendVerificationCode(
        Request $request,
        EmailVerificationCodeService $verificationCodes,
    ): RedirectResponse {
        $pending = $this->pendingVerification($request);

        if ($pending === null) {
            return redirect()->route('login');
        }

        $sent = $verificationCodes->send($pending['uid'], $pending['email'], $pending['name']);
        $status = $sent
            ? 'A new verification code was sent to '.$pending['email'].'.'
            : 'A code was sent recently, or this email is already verified. Try logging in or wait before requesting another code.';

        return redirect()->route('verification.code.show')->with('status', $status);
    }

    /**
     * @param  array{uid: string, email: string, name: string|null, email_verified: bool}  $identity
     */
    private function beginEmailVerification(
        Request $request,
        array $identity,
        string $name,
        EmailVerificationCodeService $verificationCodes,
    ): RedirectResponse {
        $verificationCodes->assertMailConfigured();
        $this->findOrCreateFirebaseUser($identity, $name);

        $pending = [
            'uid' => $identity['uid'],
            'email' => $identity['email'],
            'name' => $name,
        ];
        $request->session()->put('pending_email_verification', $pending);

        $sent = $verificationCodes->send($identity['uid'], $identity['email'], $name);
        $status = $sent
            ? 'We sent a six-digit verification code to '.$identity['email'].'. Enter it below to activate your account.'
            : 'A code was sent recently, or this email is already verified. Try logging in or wait before requesting another code.';

        return redirect()->route('verification.code.show')->with('status', $status);
    }

    /**
     * @return array{uid: string, email: string, name: string}|null
     */
    private function pendingVerification(Request $request): ?array
    {
        $pending = $request->session()->get('pending_email_verification');

        if (! is_array($pending) ||
            ! is_string($pending['uid'] ?? null) ||
            ! is_string($pending['email'] ?? null) ||
            ! is_string($pending['name'] ?? null)) {
            return null;
        }

        return [
            'uid' => $pending['uid'],
            'email' => $pending['email'],
            'name' => $pending['name'],
        ];
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
