@props(['tender', 'note', 'kind' => 'note'])
{{-- Anexo único do empenho (PDF) ou da NF (PDF/XML), A03b. Ver = baixar; Editar = enviar, substituir e remover. --}}
@php
    $isInvoice = $kind === 'invoice';
    $record = $isInvoice ? $note->invoice : $note;
    $routes = $isInvoice ? 'tenders.invoices.attachment.' : 'tenders.commitment-notes.attachment.';
    $canEdit = app(\App\Services\Permissions\PermissionResolver::class)->allows(auth()->user(), \App\Enums\Module::PostSale, \App\Enums\PermissionAction::Update);
    $has = $record->hasAttachment();
    $id = ($isInvoice ? 'invoice' : 'note').'-file-'.$note->uuid;
    $failed = $errors->has('file') && old('_attachment') === $id;
    $describedBy = $id.'-hint'.($failed ? ' '.$id.'-error' : '');
    $params = [$tender, $note];
@endphp
<div class="card-body flex min-w-0 flex-col gap-3 border-t border-line-soft" data-attachment="{{ $kind }}">
    <h3 class="text-sm font-semibold">{{ __($isInvoice ? 'post_sale.attachment.invoice_title' : 'post_sale.attachment.note_title') }}</h3>
    <div class="flex min-w-0 flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        @if ($has)
            <p class="min-w-0 text-sm [overflow-wrap:anywhere]">
                <a href="{{ route($routes.'download', $params) }}" class="link link-touch">{{ $record->attachment_original_name }}<span class="sr-only"> — {{ __('post_sale.attachment.download', ['name' => $record->attachment_original_name]) }}</span></a>
                <span class="text-ink-muted tabular-nums">· {{ strtoupper((string) $record->attachmentExtension()) }} · {{ number_format(max(1, (int) ceil($record->attachment_size / 1024)), 0, ',', '.') }} KB</span>
            </p>
            @if ($canEdit)
                <x-confirm-form :action="route($routes.'destroy', $params)" method="DELETE" :confirm="__('post_sale.attachment.confirm_remove', ['name' => $record->attachment_original_name])" class="shrink-0">
                    <button type="submit" class="btn btn-secondary text-danger-fg max-sm:w-full">{{ __('post_sale.attachment.remove') }}</button>
                </x-confirm-form>
            @endif
        @else
            <p class="text-sm text-ink-muted">{{ __('post_sale.attachment.none') }}</p>
        @endif
    </div>

    @if ($canEdit)
        <form method="POST" action="{{ route($routes.'store', $params) }}" enctype="multipart/form-data" class="flex min-w-0 flex-col gap-2 sm:flex-row sm:items-end" novalidate>
            @csrf
            <input type="hidden" name="_attachment" value="{{ $id }}">
            <div class="min-w-0 flex-1">
                <label for="{{ $id }}" class="field-label">{{ __('post_sale.attachment.'.($has ? 'replace_' : 'field_').($isInvoice ? 'invoice' : 'note')) }}</label>
                <input id="{{ $id }}" type="file" name="file" class="input py-2.5" accept="{{ $isInvoice ? 'application/pdf,.pdf,application/xml,text/xml,.xml' : 'application/pdf,.pdf' }}" aria-describedby="{{ $describedBy }}" @if ($failed) aria-invalid="true" @endif>
                <p id="{{ $id }}-hint" class="field-hint">{{ __('post_sale.attachment.'.($isInvoice ? 'hint_invoice' : 'hint_note')) }}</p>
                @if ($failed)
                    <p id="{{ $id }}-error" class="field-error">{{ $errors->first('file') }}</p>
                @endif
            </div>
            <button type="submit" class="btn btn-secondary max-sm:w-full">{{ __('post_sale.attachment.send') }}</button>
        </form>
    @endif
</div>
