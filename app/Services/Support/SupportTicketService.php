<?php

namespace App\Services\Support;

use App\Enums\SupportTicketStatus;
use App\Models\Company;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\User;
use App\Support\ActingCompany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Regras do chamado de suporte (ADR-0028): abrir, responder e encerrar. Chamado encerrado não recebe mensagem.
 */
class SupportTicketService
{
    public function __construct(private readonly SupportTicketNotifier $notifier) {}

    /**
     * @param  array{subject: string, body: string, page: ?string}  $data
     */
    public function open(User $user, array $data, ?string $userAgent): SupportTicket
    {
        $ticket = DB::transaction(function () use ($user, $data, $userAgent) {
            $ticket = new SupportTicket([
                'subject' => $data['subject'],
                'page' => $data['page'] ?? null,
                'user_agent' => $userAgent === null ? null : mb_substr(mb_scrub($userAgent), 0, 255),
            ]);
            $ticket->user_id = $user->getKey();
            $ticket->status = SupportTicketStatus::Open;
            $ticket->last_message_at = now();
            $ticket->save();
            $this->addMessage($ticket, $user, $data['body'], fromSupport: false);

            return $ticket;
        });

        $this->notifier->toSupport($ticket, $data['body']);

        return $ticket;
    }

    public function replyAsCustomer(SupportTicket $ticket, User $user, string $body): void
    {
        $ticket = $this->reply($ticket, $user, $body, fromSupport: false);

        $this->notifier->toSupport($ticket, $body);
    }

    public function replyAsSupport(SupportTicket $ticket, User $admin, string $body): void
    {
        $ticket = $this->asPlatform($ticket, fn () => $this->reply($ticket, $admin, $body, fromSupport: true));

        $this->notifier->toRequester($ticket);
    }

    public function close(SupportTicket $ticket): void
    {
        DB::transaction(function () use ($ticket) {
            $locked = $this->lockOpen($ticket);
            $locked->status = SupportTicketStatus::Closed;
            $locked->closed_at = now();
            $locked->save();
        });
    }

    public function closeAsSupport(SupportTicket $ticket): void
    {
        $this->asPlatform($ticket, fn () => $this->close($ticket));
    }

    /** Quem abriu leu a resposta: o contador do menu some. */
    public function markRead(SupportTicket $ticket, User $user): void
    {
        if ($ticket->unread_by_requester && $ticket->user_id === $user->getKey()) {
            $ticket->unread_by_requester = false;
            $ticket->save();
        }
    }

    private function reply(SupportTicket $ticket, User $author, string $body, bool $fromSupport): SupportTicket
    {
        return DB::transaction(function () use ($ticket, $author, $body, $fromSupport) {
            $locked = $this->lockOpen($ticket);
            $this->addMessage($locked, $author, $body, $fromSupport);
            $locked->status = $fromSupport ? SupportTicketStatus::Answered : SupportTicketStatus::Open;
            $locked->last_message_at = now();

            if ($fromSupport) {
                $locked->unread_by_requester = true;
            }

            $locked->save();

            return $locked;
        });
    }

    private function lockOpen(SupportTicket $ticket): SupportTicket
    {
        $locked = SupportTicket::query()->lockForUpdate()->findOrFail($ticket->getKey());

        if ($locked->isClosed()) {
            throw ValidationException::withMessages(['body' => __('support_tickets.errors.closed')]);
        }

        return $locked;
    }

    private function addMessage(SupportTicket $ticket, User $author, string $body, bool $fromSupport): void
    {
        $message = new SupportTicketMessage(['body' => $body]);
        $message->company_id = $ticket->company_id;
        $message->support_ticket_id = $ticket->getKey();
        $message->user_id = $author->getKey();
        $message->from_support = $fromSupport;
        $message->save();
    }

    /**
     * O admin da plataforma age só na empresa do chamado; na auditoria ela vê "Suporte da plataforma" (ADR-0016).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function asPlatform(SupportTicket $ticket, callable $callback): mixed
    {
        $previous = ActingCompany::current();
        ActingCompany::set(Company::query()->findOrFail($ticket->company_id));

        try {
            return $callback();
        } finally {
            ActingCompany::set($previous);
        }
    }
}
