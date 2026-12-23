<?php

namespace App;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FirebaseAuthentication
{
    /**
     * @return array{uid: string, email: string, name: string|null}
     */
    public function authenticate(
        string $email,
        string $password,
        bool $register = false,
        ?string $displayName = null,
    ): array {
        $apiKey = config('services.firebase.api_key');

        if (! is_string($apiKey) || $apiKey === '') {
            Log::error('Firebase authentication is not configured.');

            throw ValidationException::withMessages([
                'email' => 'Sign in is temporarily unavailable. Please try again later.',
            ]);
        }

        $action = $register ? 'signUp' : 'signInWithPassword';
        $payload = [
            'email' => $email,
            'password' => $password,
            'returnSecureToken' => true,
        ];
        if ($register && is_string($displayName)) {
            $payload['displayName'] = $displayName;
        }

        try {
            $response = Http::acceptJson()
                ->connectTimeout(3)
                ->timeout(10)
                ->withQueryParameters(['key' => $apiKey])
                ->post('https://identitytoolkit.googleapis.com/v1/accounts:'.$action, $payload);
        } catch (ConnectionException) {
            Log::warning('Firebase authentication could not be reached.');

            throw ValidationException::withMessages([
                'email' => 'Sign in is temporarily unavailable. Please try again later.',
            ]);
        }

        if (! $response->successful()) {
            $code = $response->json('error.message');
            $message = match (true) {
                $code === 'EMAIL_EXISTS' => 'An account with this email already exists.',
                in_array($code, ['EMAIL_NOT_FOUND', 'INVALID_PASSWORD', 'INVALID_LOGIN_CREDENTIALS', 'INVALID_EMAIL'], true) => 'The email or password is incorrect.',
                $code === 'USER_DISABLED' => 'This account has been disabled.',
                is_string($code) && (str_starts_with($code, 'WEAK_PASSWORD') || str_starts_with($code, 'PASSWORD_DOES_NOT_MEET_REQUIREMENTS')) => 'This password does not meet the account security requirements.',
                $code === 'TOO_MANY_ATTEMPTS_TRY_LATER' => 'Too many attempts. Please try again later.',
                default => null,
            };

            if ($message === null) {
                Log::error('Firebase authentication returned an unexpected error.', ['status' => $response->status()]);
                $message = 'Sign in is temporarily unavailable. Please try again later.';
            }

            throw ValidationException::withMessages(['email' => $message]);
        }

        $uid = $response->json('localId');
        $firebaseEmail = $response->json('email');
        $name = $response->json('displayName');
        $idToken = $response->json('idToken');

        if (! is_string($uid) || $uid === '' || strlen($uid) > 128 ||
            ! is_string($firebaseEmail) || Str::lower($firebaseEmail) !== Str::lower($email) ||
            ! is_string($idToken) || $idToken === '') {
            Log::error('Firebase authentication returned an invalid response.');

            throw ValidationException::withMessages([
                'email' => 'Sign in is temporarily unavailable. Please try again later.',
            ]);
        }

        if ($register) {
            $this->sendVerificationEmail($firebaseEmail, $idToken);
        } elseif (! $this->emailIsVerified($idToken)) {
            $this->sendVerificationEmail($firebaseEmail, $idToken);

            throw ValidationException::withMessages([
                'email' => 'Please verify your email before logging in. We sent a new verification link; check your inbox and spam folder.',
            ]);
        }

        return [
            'uid' => $uid,
            'email' => Str::lower($firebaseEmail),
            'name' => is_string($name) && $name !== '' ? Str::limit($name, 255, '') : null,
        ];
    }

    private function emailIsVerified(#[\SensitiveParameter] string $idToken): bool
    {
        $apiKey = config('services.firebase.api_key');

        try {
            $response = Http::acceptJson()
                ->connectTimeout(3)
                ->timeout(10)
                ->withQueryParameters(['key' => $apiKey])
                ->post('https://identitytoolkit.googleapis.com/v1/accounts:lookup', [
                    'idToken' => $idToken,
                ]);
        } catch (ConnectionException) {
            Log::warning('Firebase email verification status could not be checked.');

            throw ValidationException::withMessages([
                'email' => 'Sign in is temporarily unavailable. Please try again later.',
            ]);
        }

        if (! $response->successful()) {
            Log::error('Firebase email verification lookup failed.', ['status' => $response->status()]);

            throw ValidationException::withMessages([
                'email' => 'Sign in is temporarily unavailable. Please try again later.',
            ]);
        }

        $users = $response->json('users');
        $emailVerified = is_array($users) && is_array($users[0] ?? null)
            ? ($users[0]['emailVerified'] ?? null)
            : null;

        if (! is_bool($emailVerified)) {
            Log::error('Firebase email verification lookup returned an invalid response.');

            throw ValidationException::withMessages([
                'email' => 'Sign in is temporarily unavailable. Please try again later.',
            ]);
        }

        return $emailVerified;
    }

    private function sendVerificationEmail(string $email, #[\SensitiveParameter] string $idToken): void
    {
        $apiKey = config('services.firebase.api_key');

        try {
            $response = Http::acceptJson()
                ->connectTimeout(3)
                ->timeout(10)
                ->withQueryParameters(['key' => $apiKey])
                ->post('https://identitytoolkit.googleapis.com/v1/accounts:sendOobCode', [
                    'requestType' => 'VERIFY_EMAIL',
                    'email' => $email,
                    'idToken' => $idToken,
                ]);
        } catch (ConnectionException) {
            Log::warning('Firebase verification email could not be sent.');

            throw ValidationException::withMessages([
                'email' => 'We could not send a verification email. Please try again later.',
            ]);
        }

        if (! $response->successful()) {
            Log::warning('Firebase verification email request failed.', ['status' => $response->status()]);

            throw ValidationException::withMessages([
                'email' => 'We could not send a verification email. Please try again later.',
            ]);
        }
    }
}
