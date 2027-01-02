@props(['ticket', 'timezone', 'replyUrl', 'closeUrl', 'closedHint' => null])
{{-- Responder e encerrar; encerrado, só o aviso. --}}
@if ($ticket->isClosed())
    <p class="alert alert-warn" role="status">{{ __('support_tickets.show.closed', ['date' => $ticket->closed_at->timezone($timezone)->format('d/m/Y H:i')]) }} {{ $closedHint }}</p>
@else
    <form method="POST" action="{{ $replyUrl }}" class="card" novalidate>
        @csrf
        <div class="card-body flex flex-col gap-4">
            <x-form.textarea name="body" :label="__('support_tickets.show.reply')" :value="old('body')" required maxlength="5000" rows="5" />
            <div><button type="submit" class="btn btn-primary max-sm:w-full">{{ __('support_tickets.show.send') }}</button></div>
        </div>
    </form>
    <x-confirm-form :action="$closeUrl" method="PATCH" :confirm="__('support_tickets.show.confirm_close')">
        <button type="submit" class="btn btn-secondary max-sm:w-full">{{ __('support_tickets.show.close') }}</button>
    </x-confirm-form>
@endif
