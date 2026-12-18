<?php

namespace App;

use Google\Auth\Credentials\ServiceAccountCredentials;
use RuntimeException;

class FirebaseServiceAccount
{
    /** @var array<string, array{token: string, expires_at: int}> */
    private array $tokens = [];

    /** @param array<int, string> $scopes */
    public function accessToken(array $scopes): string
    {
        $key = implode(' ', $scopes);
        if (isset($this->tokens[$key]) && time() < $this->tokens[$key]['expires_at']) {
            return $this->tokens[$key]['token'];
        }

        $json = config('services.firebase.service_account_json');
        $path = config('services.firebase.service_account_path');
        if (is_string($json) && $json !== '') {
            $credentials = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } elseif (is_string($path) && $path !== '' && is_readable($path)) {
            $credentials = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        } else {
            throw new RuntimeException('Firebase service-account credentials are not configured.');
        }

        if (! is_array($credentials) || ($credentials['type'] ?? null) !== 'service_account') {
            throw new RuntimeException('Firebase service-account credentials are invalid.');
        }

        $auth = new ServiceAccountCredentials($scopes, $credentials);
        $result = $auth->fetchAuthToken();
        $token = $result['access_token'] ?? null;
        if (! is_string($token) || $token === '') {
            throw new RuntimeException('Firebase service-account authentication failed.');
        }

        $this->tokens[$key] = [
            'token' => $token,
            'expires_at' => time() + max(0, (int) ($result['expires_in'] ?? 0) - 60),
        ];

        return $token;
    }
}
