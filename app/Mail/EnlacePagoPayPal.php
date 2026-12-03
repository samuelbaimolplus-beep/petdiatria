<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class EnlacePagoPayPal extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $nombre, public string $montoBob, public string $montoUsd, public string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Enlace de pago | La Petdiatría');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.enlace-pago-paypal');
    }
}
