<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Mensagem de texto simples do comando ehda:mail-test (A03b): valida o SMTP sem tocar em dados de empresa.
 */
class MailTestMessage extends Mailable
{
    public function envelope(): Envelope
    {
        return new Envelope(subject: __('digest.test.subject', ['app' => config('app.name')]));
    }

    public function content(): Content
    {
        return new Content(text: 'emails.mail-test');
    }
}
