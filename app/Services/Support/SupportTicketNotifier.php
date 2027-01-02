<?php

namespace App\Services\Support;

use App\Mail\SupportTicketAnswered;
use App\Mail\SupportTicketReceived;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/**
 * Avisos por e-mail do chamado (ADR-0028), sempre pela fila. Só textos viajam na fila: o worker não tem usuário
 * logado e o escopo da empresa esconderia o chamado.
 */
class SupportTicketNotifier
{
    public function toSupport(SupportTicket $ticket, string $body): void
    {
        $ticket->loadMissing(['company', 'user']);

        foreach ($this->supportAddresses() as $address) {
            Mail::to($address)->queue(new SupportTicketReceived(
                subjectText: $ticket->subject,
                company: $ticket->company->name,
                requester: $ticket->user?->name ?? __('support_tickets.removed_user'),
                body: $body,
                page: $ticket->page,
                url: route('admin.support-tickets.show', $ticket->uuid),
            ));
        }
    }

    public function toRequester(SupportTicket $ticket): void
    {
        $user = $ticket->user()->first();

        if ($user === null || ! $user->canSignIn()) {
            return;
        }

        Mail::to($user->email)->queue(new SupportTicketAnswered(
            name: $user->name,
            subjectText: $ticket->subject,
            url: route('support-tickets.show', $ticket->uuid),
        ));
    }

    /**
     * EHDA_SUPPORT_EMAIL ou, sem ele, os admins ativos da plataforma.
     *
     * @return list<string>
     */
    private function supportAddresses(): array
    {
        $configured = config('ehda.support_email');

        return $configured
            ? [$configured]
            : User::query()->where('is_platform_admin', true)->where('active', true)->pluck('email')->all();
    }
}
