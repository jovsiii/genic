<?php

namespace App;

use Illuminate\Contracts\Cache\Store;
use RuntimeException;

class FirebaseCacheStore implements Store
{
    public function __construct(private FirebaseDatabase $database) {}

    public function get($key): mixed
    {
        $entry = $this->database->get($this->path($key));

        return $this->isActive($entry) ? $this->decode($entry) : null;
    }

    public function many(array $keys): array
    {
        $values = [];
        foreach ($keys as $key) {
            $values[$key] = $this->get($key);
        }

        return $values;
    }

    public function put($key, $value, $seconds): bool
    {
        return $this->database->put($this->path($key), $this->entry($value, $seconds));
    }

    public function putMany(array $values, $seconds): bool
    {
        foreach ($values as $key => $value) {
            $this->put($key, $value, $seconds);
        }

        return true;
    }

    public function add($key, $value, $seconds): bool
    {
        $path = $this->path($key);
        for ($attempt = 0; $attempt < 10; $attempt++) {
            [$entry, $etag] = $this->database->getWithEtag($path);
            if ($this->isActive($entry)) {
                return false;
            }
            if ($this->database->put($path, $this->entry($value, $seconds), $etag)) {
                return true;
            }
        }

        throw new RuntimeException('Firebase cache add failed after concurrent updates.');
    }

    public function increment($key, $value = 1): int
    {
        $path = $this->path($key);
        for ($attempt = 0; $attempt < 10; $attempt++) {
            [$entry, $etag] = $this->database->getWithEtag($path);
            $active = $this->isActive($entry);
            $result = ($active ? (int) $this->decode($entry) : 0) + $value;
            $updated = $this->entry($result, 0);
            if ($active) {
                $updated['expires_at'] = $entry['expires_at'];
            }
            if ($this->database->put($path, $updated, $etag)) {
                return $result;
            }
        }

        throw new RuntimeException('Firebase cache increment failed after concurrent updates.');
    }

    public function decrement($key, $value = 1): int
    {
        return $this->increment($key, -$value);
    }

    public function forever($key, $value): bool
    {
        return $this->put($key, $value, 0);
    }

    public function touch($key, $seconds): bool
    {
        $path = $this->path($key);
        for ($attempt = 0; $attempt < 10; $attempt++) {
            [$entry, $etag] = $this->database->getWithEtag($path);
            if (! $this->isActive($entry)) {
                return false;
            }
            $entry['expires_at'] = $seconds > 0 ? now()->timestamp + $seconds : 0;
            if ($this->database->put($path, $entry, $etag)) {
                return true;
            }
        }

        throw new RuntimeException('Firebase cache touch failed after concurrent updates.');
    }

    public function forget($key): bool
    {
        $this->database->delete($this->path($key));

        return true;
    }

    public function flush(): bool
    {
        $this->database->delete($this->root());

        return true;
    }

    public function getPrefix(): string
    {
        return (string) config('cache.prefix', '');
    }

    private function root(): string
    {
        return 'cache/'.hash('sha256', $this->getPrefix());
    }

    private function path(string $key): string
    {
        return $this->root().'/'.hash('sha256', $key);
    }

    /** @return array{value: string, expires_at: int} */
    private function entry(mixed $value, int $seconds): array
    {
        return [
            'value' => base64_encode(serialize($value)),
            'expires_at' => $seconds > 0 ? now()->timestamp + $seconds : 0,
        ];
    }

    private function isActive(mixed $entry): bool
    {
        if ($entry === null) {
            return false;
        }
        if (! is_array($entry) || ! is_string($entry['value'] ?? null) || ! is_int($entry['expires_at'] ?? null)) {
            throw new RuntimeException('Firebase cache entry is invalid.');
        }

        return $entry['expires_at'] === 0 || $entry['expires_at'] > now()->timestamp;
    }

    private function decode(array $entry): mixed
    {
        $value = base64_decode($entry['value'], true);
        if ($value === false) {
            throw new RuntimeException('Firebase cache value is invalid.');
        }

        return unserialize($value, ['allowed_classes' => config('cache.serializable_classes', false)]);
    }
}
