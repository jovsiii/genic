<?php

namespace App;

use Google\Auth\Credentials\ServiceAccountCredentials;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class FirebaseDatabase
{
    private ?string $accessToken = null;

    private int $accessTokenExpiresAt = 0;

    public function get(string $path): mixed
    {
        return json_decode($this->request('GET', $path)->body(), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return array{0: mixed, 1: string} */
    public function getWithEtag(string $path): array
    {
        $response = $this->request('GET', $path, headers: ['X-Firebase-ETag' => 'true']);
        $etag = $response->header('ETag');

        if (! is_string($etag) || $etag === '') {
            throw new RuntimeException('Firebase database response did not contain an ETag.');
        }

        return [json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR), $etag];
    }

    public function put(string $path, mixed $value, ?string $etag = null): bool
    {
        return $this->request('PUT', $path, $value, $etag === null ? [] : ['if-match' => $etag])->status() !== 412;
    }

    public function delete(string $path): void
    {
        $this->request('DELETE', $path);
    }

    private function request(string $method, string $path, mixed $value = null, array $headers = []): Response
    {
        $url = config('services.firebase.database_url');
        if (! is_string($url) || ! preg_match('#^https://[a-z0-9-]+(?:\.firebaseio\.com|\.[a-z0-9-]+\.firebasedatabase\.app)/?$#', $url)
            || ! preg_match('#^[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*$#', $path)) {
            throw new RuntimeException('Firebase database configuration or path is invalid.');
        }

        $request = Http::acceptJson()->connectTimeout(3)->timeout(10)
            ->withToken($this->accessToken())
            ->withHeaders($headers);

        if ($method === 'PUT') {
            $request = $request->withBody(json_encode($value, JSON_THROW_ON_ERROR), 'application/json');
        }

        $response = $request->send($method, rtrim($url, '/').'/'.$path.'.json');
        if (! $response->successful() && ! ($method === 'PUT' && $response->status() === 412 && isset($headers['if-match']))) {
            throw new RuntimeException('Firebase database request failed with status '.$response->status().'.');
        }

        return $response;
    }

    private function accessToken(): string
    {
        if ($this->accessToken !== null && time() < $this->accessTokenExpiresAt) {
            return $this->accessToken;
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

        $auth = new ServiceAccountCredentials([
            'https://www.googleapis.com/auth/firebase.database',
            'https://www.googleapis.com/auth/userinfo.email',
        ], $credentials);
        $result = $auth->fetchAuthToken();
        $token = $result['access_token'] ?? null;
        if (! is_string($token) || $token === '') {
            throw new RuntimeException('Firebase service-account authentication failed.');
        }

        $this->accessTokenExpiresAt = time() + max(0, (int) ($result['expires_in'] ?? 0) - 60);

        return $this->accessToken = $token;
    }
}
