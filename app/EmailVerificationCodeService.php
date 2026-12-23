<?php

namespace App;

use App\Mail\EmailVerificationCode;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class EmailVerificationCodeService
{
    private const CODE_LIFETIME_SECONDS = 600;

    private const RESEND_COOLDOWN_SECONDS = 60;

    private const MAX_ATTEMPTS = 5;

    public function __construct(private FirebaseDatabase $database) {}

    public function assertMailConfigured(): void
    {
        if (app()->environment('testing')) {
            return;
        }

        $smtp = config('mail.mailers.smtp');
        $sender = config('mail.from.address');
        $appKey = config('app.key');

        if (config('mail.default') !== 'smtp' ||
            ! is_array($smtp) ||
            ($smtp['host'] ?? null) !== 'smtp.gmail.com' ||
            (int) ($smtp['port'] ?? 0) !== 587 ||
            ! is_string($smtp['username'] ?? null) ||
            $smtp['username'] === '' ||
            ! is_string($smtp['password'] ?? null) ||
            $smtp['password'] === '' ||
            ! is_string($sender) ||
            $sender === '' ||
            $sender !== $smtp['username'] ||
            ! is_string($appKey) ||
            $appKey === '') {
            throw ValidationException::withMessages([
                'email' => 'Email verification is not configured. Please contact support.',
            ]);
        }
    }

    public function isVerified(string $uid, string $email): bool
    {
        $record = $this->database->get($this->path($uid));

        if ($record === null) {
            return false;
        }

        if (! is_array($record) || ! is_string($record['email'] ?? null)) {
            throw new RuntimeException('Firebase email verification record is invalid.');
        }

        return $record['email'] === Str::lower($email) && is_int($record['verified_at'] ?? null);
    }

    public function send(string $uid, string $email, string $name): bool
    {
        $this->assertMailConfigured();

        $email = Str::lower($email);
        $path = $this->path($uid);
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $appKey = config('app.key');

        if (! is_string($appKey) || $appKey === '') {
            throw new RuntimeException('The application key is not configured.');
        }

        for ($attempt = 0; $attempt < 5; $attempt++) {
            [$record, $etag] = $this->database->getWithEtag($path);

            if ($record !== null && ! is_array($record)) {
                throw new RuntimeException('Firebase email verification record is invalid.');
            }

            if (is_array($record)) {
                if (! is_string($record['email'] ?? null)) {
                    throw new RuntimeException('Firebase email verification record is invalid.');
                }

                if ($record['email'] === $email && is_int($record['verified_at'] ?? null)) {
                    return false;
                }

                if ($record['email'] === $email &&
                    is_int($record['resend_after'] ?? null) &&
                    $record['resend_after'] > now()->timestamp) {
                    return false;
                }
            }

            $newRecord = [
                'email' => $email,
                'code_hash' => hash_hmac('sha256', $code, $appKey),
                'expires_at' => now()->timestamp + self::CODE_LIFETIME_SECONDS,
                'attempts' => 0,
                'resend_after' => now()->timestamp + self::RESEND_COOLDOWN_SECONDS,
            ];

            if ($this->database->put($path, $newRecord, $etag)) {
                try {
                    Mail::to($email)->send(new EmailVerificationCode($name, $code));
                } catch (TransportExceptionInterface $exception) {
                    Log::warning('Gmail SMTP could not send an email verification code.', [
                        'exception' => $exception::class,
                    ]);

                    throw ValidationException::withMessages([
                        'email' => 'We could not send a verification code. Please try again later.',
                    ]);
                }

                return true;
            }
        }

        throw new RuntimeException('Could not save an email verification code after concurrent updates.');
    }

    public function verify(string $uid, string $email, string $code): void
    {
        $email = Str::lower($email);
        $path = $this->path($uid);
        $appKey = config('app.key');

        if (! is_string($appKey) || $appKey === '') {
            throw new RuntimeException('The application key is not configured.');
        }

        for ($attempt = 0; $attempt < 5; $attempt++) {
            [$record, $etag] = $this->database->getWithEtag($path);

            if (! is_array($record) || ($record['email'] ?? null) !== $email) {
                $this->throwInvalidCode();
            }

            if (is_int($record['verified_at'] ?? null)) {
                return;
            }

            $codeHash = $record['code_hash'] ?? null;
            $expiresAt = $record['expires_at'] ?? null;
            $attempts = $record['attempts'] ?? null;

            if (! is_string($codeHash) || ! is_int($expiresAt) || ! is_int($attempts)) {
                throw new RuntimeException('Firebase email verification record is invalid.');
            }

            if ($expiresAt <= now()->timestamp) {
                throw ValidationException::withMessages([
                    'code' => 'This code has expired. Request a new one.',
                ]);
            }

            if ($attempts >= self::MAX_ATTEMPTS) {
                throw ValidationException::withMessages([
                    'code' => 'Too many incorrect codes. Request a new one.',
                ]);
            }

            if (! hash_equals($codeHash, hash_hmac('sha256', $code, $appKey))) {
                $record['attempts']++;

                if ($this->database->put($path, $record, $etag)) {
                    $message = $record['attempts'] >= self::MAX_ATTEMPTS
                        ? 'Too many incorrect codes. Request a new one.'
                        : 'That code is incorrect. Check it and try again.';

                    throw ValidationException::withMessages(['code' => $message]);
                }

                continue;
            }

            if ($this->database->put($path, [
                'email' => $email,
                'verified_at' => now()->timestamp,
            ], $etag)) {
                return;
            }
        }

        throw new RuntimeException('Could not verify the email code after concurrent updates.');
    }

    private function path(string $uid): string
    {
        return 'email_verification_codes/'.hash('sha256', $uid);
    }

    private function throwInvalidCode(): never
    {
        throw ValidationException::withMessages([
            'code' => 'This code is invalid or has expired. Request a new one.',
        ]);
    }
}
