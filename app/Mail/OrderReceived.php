<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderReceived extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array{
     *     customer_name: string,
     *     customer_email: string,
     *     customer_phone: string,
     *     delivery_address: string,
     *     items: list<array{name: string, size: ?string, quantity: int, unit_price_cents: int, line_total_cents: int}>,
     *     subtotal_cents: int,
     *     shipping_fee_cents: int,
     *     total_cents: int,
     *     currency: string,
     *     created_at: string
     * }  $order
     */
    public function __construct(
        public readonly string $orderId,
        public readonly array $order,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'New GENIC order '.$this->orderId,
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.order-received',
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
