@php $timezone = auth()->user()->company->timezone(); @endphp
<x-layouts.app :title="__('support_tickets.title')">
    <x-page-header help="support_tickets" :title="__('support_tickets.title')" :subtitle="__('support_tickets.subtitle')">
        <x-slot:actions>
            <a href="{{ route('support-tickets.create', array_filter(['page' => $page])) }}" class="btn btn-primary">{{ __('support_tickets.new') }}</a>
        </x-slot:actions>
    </x-page-header>

    <section class="card">
        @if ($tickets->isEmpty())
            <x-empty-state :title="__('support_tickets.empty_title')" :text="__('support_tickets.empty_text')" icon="support" />
        @else
            <table class="rtable">
                <thead>
                    <tr>
                        <th scope="col">{{ __('support_tickets.columns.subject') }}</th>
                        <th scope="col">{{ __('support_tickets.columns.requester') }}</th>
                        <th scope="col">{{ __('support_tickets.columns.status') }}</th>
                        <th scope="col">{{ __('support_tickets.columns.last_message') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($tickets as $ticket)
                        <tr>
                            <td data-label="{{ __('support_tickets.columns.subject') }}" class="cell-main">
                                <span class="flex min-w-0 flex-wrap items-center gap-2">
                                    <a href="{{ route('support-tickets.show', $ticket) }}" class="link link-touch font-medium">{{ $ticket->subject }}</a>
                                    @if ($ticket->unread_by_requester && $ticket->user_id === auth()->id())
                                        <span class="badge badge-brand">{{ __('support_tickets.new_reply') }}</span>
                                    @endif
                                </span>
                            </td>
                            <td data-label="{{ __('support_tickets.columns.requester') }}">{{ $ticket->user?->name ?? __('support_tickets.removed_user') }}</td>
                            <td data-label="{{ __('support_tickets.columns.status') }}"><span class="badge justify-self-start {{ $ticket->status->badgeClass() }}">{{ $ticket->status->label() }}</span></td>
                            <td data-label="{{ __('support_tickets.columns.last_message') }}" class="whitespace-nowrap tabular-nums">{{ $ticket->last_message_at->timezone($timezone)->format('d/m/Y H:i') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-list-footer :paginator="$tickets" :label="trans_choice('support_tickets.count', $tickets->total(), ['count' => $tickets->total()])" />
        @endif
    </section>
</x-layouts.app>
