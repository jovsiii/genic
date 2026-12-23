<?php

namespace Tests\Feature;

use App\EmailVerificationCodeService;
use App\FirebaseDatabase;
use App\Mail\EmailVerificationCode;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class EmailVerificationCodeServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.key' => 'test-application-key']);
    }

    public function test_it_sends_and_persists_a_six_digit_code_with_a_ten_minute_expiry(): void
    {
        $this->freezeTime();
        Mail::fake();
        $record = null;
        $this->bindCodeDatabase($record);

        $sent = app(EmailVerificationCodeService::class)->send('uid-123', 'Alex@example.com', 'Alex');
        $mail = Mail::sent(EmailVerificationCode::class)->first();

        $this->assertTrue($sent);
        $this->assertNotNull($mail);
        $this->assertMatchesRegularExpression('/\A[0-9]{6}\z/', $mail->code);
        $this->assertSame('alex@example.com', $record['email']);
        $this->assertSame(now()->addMinutes(10)->timestamp, $record['expires_at']);
        $this->assertSame(0, $record['attempts']);
        $this->assertArrayNotHasKey('code', $record);
        $this->assertNotSame($mail->code, $record['code_hash']);
        Mail::assertSent(EmailVerificationCode::class);
    }

    public function test_it_does_not_send_another_code_during_the_resend_cooldown(): void
    {
        Mail::fake();
        $record = null;
        $this->bindCodeDatabase($record);
        $service = app(EmailVerificationCodeService::class);

        $this->assertTrue($service->send('uid-123', 'alex@example.com', 'Alex'));
        $this->assertFalse($service->send('uid-123', 'alex@example.com', 'Alex'));

        $this->assertSame(0, $record['attempts']);
        $this->travel(60)->seconds();
        $this->assertTrue($service->send('uid-123', 'alex@example.com', 'Alex'));
        Mail::assertSent(EmailVerificationCode::class, 2);
    }

    public function test_it_marks_the_email_verified_and_invalidates_the_code(): void
    {
        $this->freezeTime();
        Mail::fake();
        $record = null;
        $this->bindCodeDatabase($record);
        $service = app(EmailVerificationCodeService::class);
        $service->send('uid-123', 'alex@example.com', 'Alex');
        $code = Mail::sent(EmailVerificationCode::class)->first()->code;

        $service->verify('uid-123', 'alex@example.com', $code);

        $this->assertSame([
            'email' => 'alex@example.com',
            'verified_at' => now()->timestamp,
        ], $record);
        $this->assertTrue($service->isVerified('uid-123', 'alex@example.com'));
    }

    public function test_it_expires_codes_after_ten_minutes(): void
    {
        $this->freezeTime();
        Mail::fake();
        $record = null;
        $this->bindCodeDatabase($record);
        $service = app(EmailVerificationCodeService::class);
        $service->send('uid-123', 'alex@example.com', 'Alex');
        $code = Mail::sent(EmailVerificationCode::class)->first()->code;
        $this->travel(10)->minutes();

        try {
            $service->verify('uid-123', 'alex@example.com', $code);
            $this->fail('An expired code was accepted.');
        } catch (ValidationException $exception) {
            $this->assertSame('This code has expired. Request a new one.', $exception->errors()['code'][0]);
        }

        $this->assertArrayHasKey('code_hash', $record);
    }

    public function test_it_limits_incorrect_code_attempts_to_five(): void
    {
        Mail::fake();
        $record = null;
        $this->bindCodeDatabase($record);
        $service = app(EmailVerificationCodeService::class);
        $service->send('uid-123', 'alex@example.com', 'Alex');
        $sentCode = Mail::sent(EmailVerificationCode::class)->first()->code;
        $wrongCode = $sentCode === '000000' ? '000001' : '000000';

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            try {
                $service->verify('uid-123', 'alex@example.com', $wrongCode);
                $this->fail('An incorrect code was accepted.');
            } catch (ValidationException $exception) {
                $message = $attempt === 5
                    ? 'Too many incorrect codes. Request a new one.'
                    : 'That code is incorrect. Check it and try again.';
                $this->assertSame($message, $exception->errors()['code'][0]);
            }
        }

        try {
            $service->verify('uid-123', 'alex@example.com', $wrongCode);
            $this->fail('A code was accepted after the attempt limit was reached.');
        } catch (ValidationException $exception) {
            $this->assertSame('Too many incorrect codes. Request a new one.', $exception->errors()['code'][0]);
        }

        $this->assertSame(5, $record['attempts']);
    }

    public function test_it_rejects_the_log_mailer_outside_the_testing_environment(): void
    {
        $this->app['env'] = 'production';
        config(['mail.default' => 'log']);
        $service = app(EmailVerificationCodeService::class);

        $this->expectException(ValidationException::class);
        $service->assertMailConfigured();
    }

    public function test_verification_email_escapes_the_name(): void
    {
        $content = (new EmailVerificationCode('<script>alert(1)</script>', '123456'))->render();

        $this->assertStringContainsString('&lt;script&gt;', $content);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $content);
    }

    private function bindCodeDatabase(?array &$record): void
    {
        $path = 'email_verification_codes/'.hash('sha256', 'uid-123');
        $version = 0;
        $database = Mockery::mock(FirebaseDatabase::class);
        $database->shouldReceive('get')->with($path)->andReturnUsing(
            function () use (&$record): ?array {
                return $record;
            },
        );
        $database->shouldReceive('getWithEtag')->with($path)->andReturnUsing(
            function () use (&$record, &$version): array {
                return [$record, (string) $version];
            },
        );
        $database->shouldReceive('put')->with($path, Mockery::type('array'), Mockery::type('string'))
            ->andReturnUsing(function (string $actualPath, array $value, string $etag) use (&$record, &$version, $path): bool {
                if ($actualPath !== $path || $etag !== (string) $version) {
                    return false;
                }

                $record = $value;
                $version++;

                return true;
            });
        $this->app->instance(FirebaseDatabase::class, $database);
    }
}
