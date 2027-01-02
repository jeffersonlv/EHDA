@props(['ticket', 'timezone', 'forSupport' => false])
{{-- Conversa do chamado. O cliente vê "Suporte" no lugar do nome do admin da plataforma. --}}
<section class="card">
    <div class="card-header"><h2 class="section-title">{{ __('support_tickets.show.conversation') }}</h2></div>
    <ol class="flex flex-col gap-4 p-4 sm:p-5">
        @foreach ($ticket->messages as $message)
            <li @class(['rounded-lg border border-line p-4', 'bg-brand-50' => $message->from_support, 'bg-surface-alt' => ! $message->from_support])>
                <p class="flex flex-wrap items-baseline gap-x-2 text-sm">
                    <strong class="font-semibold">{{ $message->from_support && ! $forSupport ? __('support_tickets.support_author') : ($message->user?->name ?? __('support_tickets.removed_user')) }}</strong>
                    <span class="text-xs tabular-nums text-ink-muted">{{ $message->created_at->timezone($timezone)->format('d/m/Y H:i') }}</span>
                </p>
                <p class="mt-2 whitespace-pre-line text-sm leading-relaxed [overflow-wrap:anywhere]">{{ $message->body }}</p>
            </li>
        @endforeach
    </ol>
</section>
