<?php

namespace App\Modules\Checkout\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Enlace para aceptar los boletos que alguien le transfirió.
 */
class TicketTransferOfferMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $senderName,
        public readonly string $eventName,
        public readonly ?string $eventDate,
        public readonly int $tickets,
        public readonly string $acceptUrl,
        public readonly string $expiresAt,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->senderName} te envió boletos para {$this->eventName}");
    }

    public function content(): Content
    {
        return new Content(view: 'checkout.mail.transfer-offer');
    }
}
