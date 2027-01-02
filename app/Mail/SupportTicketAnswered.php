<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\HtmlString;

/**
 * Aviso ao cliente: o suporte respondeu o chamado (ADR-0028). A resposta em si fica no sistema.
 */
class SupportTicketAnswered extends Mailable
{
    use Queueable;

    public function __construct(
        public readonly string $name,
        public readonly string $subjectText,
        public readonly string $url,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('support_tickets.mail.answered_subject', ['subject' => $this->subjectText]));
    }

    public function content(): Content
    {
        return new Content(text: 'emails.support-ticket-answered', with: ['text' => new HtmlString(implode("\n\n", [
            __('support_tickets.mail.greeting', ['name' => $this->name]),
            __('support_tickets.mail.answered', ['subject' => $this->subjectText]),
            __('support_tickets.mail.open', ['url' => $this->url]),
        ]))]);
    }
}
