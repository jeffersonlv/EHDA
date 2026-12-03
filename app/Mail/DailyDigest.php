<?php

namespace App\Mail;

use App\Services\Digest\DigestBuilder;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Symfony\Component\Mime\Email;

/**
 * E-mail do resumo diário (A03b). Montado a partir do array do DigestBuilder; sem imagens, CDN nem valores em R$.
 */
class DailyDigest extends Mailable
{
    /**
     * @param  array<string, mixed>  $digest
     */
    public readonly string $name;

    public function __construct(string $name, public readonly array $digest)
    {
        $this->name = DigestBuilder::line($name);
        // REV12-04: a parte de texto simples sai sem escape de HTML (D'água, A & B), montada a partir do mesmo dado.
        $this->withSymfonyMessage(fn (Email $message) => $message->text($this->plainText()));
    }

    public function plainText(): string
    {
        return html_entity_decode(view('emails.digest-text', ['name' => $this->name, 'digest' => $this->digest])->render(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    public function envelope(): Envelope
    {
        $date = $this->digest['date'];

        return new Envelope(subject: __('digest.mail.subject', ['date' => $date->format('d/m/Y')]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.digest');
    }

    public function headers(): Headers
    {
        return new Headers(text: ['List-Unsubscribe' => '<'.$this->digest['unsubscribe'].'>', 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click']);
    }
}
