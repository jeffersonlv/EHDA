<?php

namespace App\Http\Controllers\Support;

use App\Http\Controllers\Controller;
use App\Http\Requests\Support\OpenTicketRequest;
use App\Http\Requests\Support\ReplyTicketRequest;
use App\Models\SupportTicket;
use App\Services\Support\SupportTicketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Chamados de suporte do cliente (ADR-0028).
 */
class TicketController extends Controller
{
    public function index(Request $request): View
    {
        return view('support-tickets.index', [
            'tickets' => SupportTicket::query()
                ->visibleTo($request->user())
                ->with('user')
                ->orderByDesc('last_message_at')
                ->orderByDesc('id')
                ->paginate(15),
            'page' => $this->previousPage($request),
        ]);
    }

    public function create(Request $request): View
    {
        $page = $request->query('page');

        return view('support-tickets.create', ['page' => is_string($page) ? mb_substr($page, 0, 255) : $this->previousPage($request)]);
    }

    public function store(OpenTicketRequest $request, SupportTicketService $tickets): RedirectResponse
    {
        $ticket = $tickets->open($request->user(), $request->validated(), $request->userAgent());

        return redirect()->route('support-tickets.show', $ticket)->with('status', __('support_tickets.flash.opened'));
    }

    public function show(Request $request, SupportTicket $ticket, SupportTicketService $tickets): View
    {
        $this->authorize('view', $ticket);

        $tickets->markRead($ticket, $request->user());

        return view('support-tickets.show', ['ticket' => $ticket->load(['user', 'messages.user'])]);
    }

    public function reply(ReplyTicketRequest $request, SupportTicket $ticket, SupportTicketService $tickets): RedirectResponse
    {
        $this->authorize('update', $ticket);

        $tickets->replyAsCustomer($ticket, $request->user(), $request->validated('body'));

        return redirect()->route('support-tickets.show', $ticket)->with('status', __('support_tickets.flash.replied'));
    }

    public function close(SupportTicket $ticket, SupportTicketService $tickets): RedirectResponse
    {
        $this->authorize('update', $ticket);

        $tickets->close($ticket);

        return redirect()->route('support-tickets.show', $ticket)->with('status', __('support_tickets.flash.closed'));
    }

    /** Tela de onde o usuário veio (só o caminho, deste site), para ele não precisar explicar onde estava. */
    private function previousPage(Request $request): ?string
    {
        $parts = parse_url((string) $request->headers->get('referer', ''));

        if (! is_array($parts) || ($parts['host'] ?? null) !== $request->getHost()) {
            return null;
        }

        $path = $parts['path'] ?? '/';

        return str_starts_with($path, '/chamados') ? null : mb_substr($path, 0, 255);
    }
}
