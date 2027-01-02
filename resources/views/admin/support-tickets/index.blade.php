@php
    use App\Enums\SupportTicketStatus;
    $timezone = config('ehda.default_timezone');
@endphp
<x-layouts.admin :title="__('support_tickets.title')">
    <x-page-header help="admin_support_tickets" :title="__('support_tickets.title')" :subtitle="__('support_tickets.admin.subtitle')" />

    <section class="card">
        <form method="GET" action="{{ route('admin.support-tickets.index') }}" class="filter-bar" x-data="filterBar" :data-collapsed="isCollapsed()">
            <x-filter-toggle />
            <div class="filter-field">
                <label for="status" class="field-label">{{ __('support_tickets.columns.status') }}</label>
                <select x-picker id="status" name="status" class="input">
                    <option value="">{{ __('support_tickets.admin.all_status') }}</option>
                    @foreach (SupportTicketStatus::cases() as $case)
                        <option value="{{ $case->value }}" @selected($status === $case)>{{ $case->label() }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn btn-secondary max-sm:flex-1">{{ __('app.actions.filter') }}</button>
        </form>

        @if ($tickets->isEmpty())
            <x-empty-state :title="__('support_tickets.admin.empty_title')" :text="__('support_tickets.admin.empty_text')" icon="support" />
        @else
            <table class="rtable">
                <thead>
                    <tr>
                        <th scope="col">{{ __('support_tickets.columns.subject') }}</th>
                        <th scope="col">{{ __('support_tickets.columns.company') }}</th>
                        <th scope="col">{{ __('support_tickets.columns.requester') }}</th>
                        <th scope="col">{{ __('support_tickets.columns.status') }}</th>
                        <th scope="col">{{ __('support_tickets.columns.last_message') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($tickets as $ticket)
                        <tr @class(['row-pending' => $ticket->status === SupportTicketStatus::Open])>
                            <td data-label="{{ __('support_tickets.columns.subject') }}" class="cell-main"><a href="{{ route('admin.support-tickets.show', $ticket->uuid) }}" class="link link-touch font-medium">{{ $ticket->subject }}</a></td>
                            <td data-label="{{ __('support_tickets.columns.company') }}">{{ $ticket->company->name }}</td>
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
</x-layouts.admin>
