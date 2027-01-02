<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\HtmlString;

/**
 * Aviso ao suporte: chamado novo ou nova mensagem do cliente (ADR-0028). Texto simples.
 */
class SupportTicketReceived extends Mailable
{
    use Queueable;

    public function __construct(
        public readonly string $subjectText,
        public readonly string $company,
        public readonly string $requester,
        public readonly string $body,
        public readonly ?string $page,
        public readonly string $url,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('support_tickets.mail.received_subject', ['company' => $this->company, 'subject' => $this->subjectText]));
    }

    public function content(): Content
    {
        // Texto simples: sem escape de HTML (aspas e "&" saem como foram digitados).
        return new Content(text: 'emails.support-ticket-received', with: ['text' => new HtmlString(implode("\n", array_filter([
            __('support_tickets.mail.from', ['requester' => $this->requester, 'company' => $this->company]),
            __('support_tickets.mail.about', ['subject' => $this->subjectText]),
            $this->page === null ? null : __('support_tickets.mail.page', ['page' => $this->page]),
            "\n".$this->body."\n",
            __('support_tickets.mail.open', ['url' => $this->url]),
        ])))]);
    }
}
