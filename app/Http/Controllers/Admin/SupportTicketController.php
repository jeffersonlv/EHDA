<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SupportTicketStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Support\ReplyTicketRequest;
use App\Services\Support\SupportTicketQueue;
use App\Services\Support\SupportTicketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Chamados de todas as empresas, para o admin da plataforma (ADR-0028). O chamado vem por UUID pela
 * SupportTicketQueue, sem binding: o escopo da empresa não enxerga nada para quem não tem empresa.
 */
class SupportTicketController extends Controller
{
    public function __construct(
        private readonly SupportTicketQueue $queue,
        private readonly SupportTicketService $tickets,
    ) {}

    public function index(Request $request): View
    {
        $value = $request->query('status');
        $status = is_string($value) ? SupportTicketStatus::tryFrom($value) : null;

        return view('admin.support-tickets.index', ['tickets' => $this->queue->paginate($status), 'status' => $status]);
    }

    public function show(string $ticket): View
    {
        return view('admin.support-tickets.show', ['ticket' => $this->queue->find($ticket)]);
    }

    public function reply(ReplyTicketRequest $request, string $ticket): RedirectResponse
    {
        $this->tickets->replyAsSupport($this->queue->find($ticket), $request->user(), $request->validated('body'));

        return redirect()->route('admin.support-tickets.show', $ticket)->with('status', __('support_tickets.flash.answered'));
    }

    public function close(string $ticket): RedirectResponse
    {
        $this->tickets->closeAsSupport($this->queue->find($ticket));

        return redirect()->route('admin.support-tickets.show', $ticket)->with('status', __('support_tickets.flash.closed'));
    }
}
