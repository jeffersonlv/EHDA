@php
    $timezone = config('ehda.default_timezone');
    $requester = $ticket->user;
    $canAccess = $requester !== null && $requester->active && $ticket->company->isActive();
@endphp
<x-layouts.admin :title="$ticket->subject">
    <x-page-header help="admin_support_tickets_show" :title="$ticket->subject" :breadcrumbs="[['label' => __('support_tickets.title'), 'url' => route('admin.support-tickets.index')], ['label' => $ticket->subject]]">
        <x-slot:actions>
            <div><span class="badge {{ $ticket->status->badgeClass() }}">{{ $ticket->status->label() }}</span></div>
        </x-slot:actions>
    </x-page-header>

    <section class="card">
        <div class="card-header"><h2 class="section-title">{{ __('support_tickets.show.details') }}</h2></div>
        <div class="card-body flex flex-col gap-4">
            <dl class="grid gap-4 text-sm sm:grid-cols-2">
                <div><dt class="text-xs font-semibold text-ink-muted">{{ __('support_tickets.columns.company') }}</dt><dd><a href="{{ route('admin.companies.edit', $ticket->company) }}" class="link">{{ $ticket->company->name }}</a></dd></div>
                <div><dt class="text-xs font-semibold text-ink-muted">{{ __('support_tickets.fields.opened_by') }}</dt><dd class="[overflow-wrap:anywhere]">{{ $requester?->name ?? __('support_tickets.removed_user') }} @if ($requester)<span class="text-ink-muted">({{ $requester->email }})</span>@endif</dd></div>
                <div><dt class="text-xs font-semibold text-ink-muted">{{ __('support_tickets.fields.page') }}</dt><dd class="[overflow-wrap:anywhere]">{{ $ticket->page ?? __('app.common.none') }}</dd></div>
                <div><dt class="text-xs font-semibold text-ink-muted">{{ __('support_tickets.fields.opened_at') }}</dt><dd class="tabular-nums">{{ $ticket->created_at->timezone($timezone)->format('d/m/Y H:i') }}</dd></div>
                <div class="sm:col-span-2"><dt class="text-xs font-semibold text-ink-muted">{{ __('support_tickets.fields.browser') }}</dt><dd class="text-xs text-ink-muted [overflow-wrap:anywhere]">{{ $ticket->user_agent ?? __('app.common.none') }}</dd></div>
            </dl>
            @if ($canAccess)
                <x-confirm-form :action="route('support.impersonation.start', [$ticket->company, $requester])" :confirm="__('support.start.confirm', ['name' => $requester->name])">
                    <button type="submit" class="btn btn-secondary max-sm:w-full">{{ __('support_tickets.show.access_as', ['name' => $requester->name]) }}</button>
                </x-confirm-form>
            @endif
        </div>
    </section>

    <x-support-tickets.thread :ticket="$ticket" :timezone="$timezone" for-support />
    <x-support-tickets.actions :ticket="$ticket" :timezone="$timezone" :reply-url="route('admin.support-tickets.reply', $ticket->uuid)" :close-url="route('admin.support-tickets.close', $ticket->uuid)" />
</x-layouts.admin>
