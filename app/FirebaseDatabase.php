<?php

namespace App;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class FirebaseDatabase
{
    public function __construct(private FirebaseServiceAccount $serviceAccount) {}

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

    /** @return array{0: mixed, 1: string} */
    public function getRootWithEtag(): array
    {
        $response = $this->request('GET', '', headers: ['X-Firebase-ETag' => 'true'], allowRoot: true);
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

    public function putRoot(mixed $value, string $etag): bool
    {
        return $this->request('PUT', '', $value, ['if-match' => $etag], allowRoot: true)->status() !== 412;
    }

    public function delete(string $path): void
    {
        $this->request('DELETE', $path);
    }

    private function request(string $method, string $path, mixed $value = null, array $headers = [], bool $allowRoot = false): Response
    {
        $url = config('services.firebase.database_url');
        if (! is_string($url) || ! preg_match('#^https://[a-z0-9-]+(?:\.firebaseio\.com|\.[a-z0-9-]+\.firebasedatabase\.app)/?$#', $url)
            || ($allowRoot ? $path !== '' : ! preg_match('#^[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*$#', $path))) {
            throw new RuntimeException('Firebase database configuration or path is invalid.');
        }

        $request = Http::acceptJson()->connectTimeout(3)->timeout(10)
            ->withToken($this->serviceAccount->accessToken([
                'https://www.googleapis.com/auth/firebase.database',
                'https://www.googleapis.com/auth/userinfo.email',
            ]))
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
}
