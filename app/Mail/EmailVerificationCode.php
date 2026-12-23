<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class EmailVerificationCode extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly string $name, public readonly string $code) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your GENIC verification code',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.email-verification-code',
        );
    }
}
