@php $timezone = auth()->user()->company->timezone(); @endphp
<x-layouts.app :title="$ticket->subject">
    <x-page-header help="support_tickets_show" :title="$ticket->subject" :breadcrumbs="[['label' => __('support_tickets.title'), 'url' => route('support-tickets.index')], ['label' => $ticket->subject]]">
        <x-slot:actions>
            <div><span class="badge {{ $ticket->status->badgeClass() }}">{{ $ticket->status->label() }}</span></div>
        </x-slot:actions>
    </x-page-header>

    <x-support-tickets.thread :ticket="$ticket" :timezone="$timezone" />
    <x-support-tickets.actions :ticket="$ticket" :timezone="$timezone" :reply-url="route('support-tickets.reply', $ticket)" :close-url="route('support-tickets.close', $ticket)" :closed-hint="__('support_tickets.show.closed_hint')" />
</x-layouts.app>
