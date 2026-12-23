<?php

namespace App;

use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\UserProvider;
use RuntimeException;

class FirebaseUserProvider implements UserProvider
{
    public function __construct(private FirebaseDatabase $database) {}

    /** @param array{uid: string, email: string, name: string|null, email_verified: bool} $identity */
    public function findOrCreate(array $identity, string $name): GenericUser
    {
        $path = $this->userPath($identity['uid']);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            [$profile, $etag] = $this->database->getWithEtag($path);
            if ($profile !== null) {
                return $this->makeUser($profile, $identity['uid']);
            }

            $profile = [
                'id' => $identity['uid'],
                'firebase_uid' => $identity['uid'],
                'email' => $identity['email'],
                'name' => $name,
            ];
            if ($this->database->put($path, $profile, $etag)) {
                $user = $this->makeUser($profile, $identity['uid']);
                event(new Registered($user));

                return $user;
            }
        }

        throw new RuntimeException('Could not create Firebase user after concurrent updates.');
    }

    public function retrieveById($identifier): ?Authenticatable
    {
        if (! is_string($identifier) || $identifier === '' || strlen($identifier) > 128) {
            return null;
        }

        $profile = $this->database->get($this->userPath($identifier));

        return $profile === null ? null : $this->makeUser($profile, $identifier);
    }

    public function retrieveByToken($identifier, #[\SensitiveParameter] $token): ?Authenticatable
    {
        $user = $this->retrieveById($identifier);
        $stored = $user?->getRememberToken();

        return is_string($stored) && is_string($token) && hash_equals($stored, $token) ? $user : null;
    }

    public function updateRememberToken(Authenticatable $user, #[\SensitiveParameter] $token): void
    {
        $id = $user->getAuthIdentifier();
        $path = $this->userPath($id);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            [$profile, $etag] = $this->database->getWithEtag($path);
            $this->makeUser($profile, $id);
            $profile['remember_token'] = $token;
            if ($this->database->put($path, $profile, $etag)) {
                $user->setRememberToken($token);

                return;
            }
        }

        throw new RuntimeException('Could not update Firebase remember token after concurrent updates.');
    }

    public function retrieveByCredentials(#[\SensitiveParameter] array $credentials): ?Authenticatable
    {
        throw new RuntimeException('Authenticate credentials with Firebase Authentication.');
    }

    public function validateCredentials(Authenticatable $user, #[\SensitiveParameter] array $credentials): bool
    {
        throw new RuntimeException('Authenticate credentials with Firebase Authentication.');
    }

    public function rehashPasswordIfRequired(Authenticatable $user, #[\SensitiveParameter] array $credentials, bool $force = false): void {}

    private function userPath(string $id): string
    {
        return 'users/'.hash('sha256', $id);
    }

    private function makeUser(mixed $profile, string $id): GenericUser
    {
        if (! is_array($profile) || ($profile['id'] ?? null) !== $id ||
            ($profile['firebase_uid'] ?? null) !== $id ||
            ! is_string($profile['email'] ?? null) || ! is_string($profile['name'] ?? null)) {
            throw new RuntimeException('Firebase user profile is invalid.');
        }

        $profile['remember_token'] ??= null;

        return new GenericUser($profile);
    }
}
