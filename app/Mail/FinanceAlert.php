<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Alerta do financeiro da plataforma (A06). Só vai para admins que ligaram o switch; texto simples, sem dados de empresa.
 */
class FinanceAlert extends Mailable
{
    /** @param  list<string>  $lines */
    public function __construct(public readonly array $lines) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('finance.alerts.subject', ['app' => config('app.name')]));
    }

    public function content(): Content
    {
        return new Content(text: 'emails.finance-alert');
    }
}
