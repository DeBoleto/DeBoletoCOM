<?php

namespace App\Modules\Checkout\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Aviso a quien envió los boletos: ya los aceptaron.
 */
class TicketTransferAcceptedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $eventName,
        public readonly int $tickets,
        public readonly string $recipient,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Aceptaron tus boletos para {$this->eventName}");
    }

    public function content(): Content
    {
        return new Content(view: 'checkout.mail.transfer-accepted');
    }
}
