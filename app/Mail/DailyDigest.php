<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/**
 * E-mail do resumo diário (A03b). Montado a partir do array do DigestBuilder; sem imagens, CDN nem valores em R$.
 */
class DailyDigest extends Mailable
{
    /**
     * @param  array<string, mixed>  $digest
     */
    public function __construct(public readonly string $name, public readonly array $digest) {}

    public function envelope(): Envelope
    {
        $date = $this->digest['date'];

        return new Envelope(subject: __('digest.mail.subject', ['date' => $date->format('d/m/Y')]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.digest', text: 'emails.digest-text');
    }

    public function headers(): Headers
    {
        return new Headers(text: ['List-Unsubscribe' => '<'.$this->digest['unsubscribe'].'>']);
    }
}
