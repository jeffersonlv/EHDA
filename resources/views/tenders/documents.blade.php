@php
    use App\Enums\Module;
    $sessionDate = $tender->sessionDate($company);
    $local = $tender->localSessionAt($company);
    $alertIds = $alerts->pluck('id')->all();
    $kb = fn (int $bytes) => $bytes >= 1048576
        ? number_format($bytes / 1048576, 1, ',', '.').' MB'
        : number_format(max(1, round($bytes / 1024)), 0, ',', '.').' KB';
@endphp
<x-layouts.app :title="$tender->number.' · '.__('tenders.nav.documents')">
    <x-tenders.header :tender="$tender" :company="$company" :informed="$informed" active="documents" />

    @if ($alerts->isNotEmpty())
        <div class="alert alert-err" role="status">
            <div>
                <p class="font-semibold">{{ trans_choice('tenders.documents.alert', $alerts->count(), ['count' => $alerts->count(), 'date' => $local->format(__('app.formats.date'))]) }}</p>
                <p>{{ __('tenders.documents.alert_text') }}</p>
            </div>
        </div>
    @endif

    {{-- Documentos gerais vinculados --}}
    <section class="card" data-collapsible :data-collapsed="isCollapsed()" x-data="documentPicker" data-label-none="{{ __('tenders.documents.attach_submit') }}" data-label-one="{{ __('tenders.documents.attach_submit_one') }}" data-label-count="{{ __('tenders.documents.attach_submit_count') }}">
        <div class="card-header">
            <div>
                <h2 class="section-title">{{ __('tenders.documents.general_title', ['count' => $tender->generalDocuments->count()]) }}</h2>
                <p class="text-sm text-ink-muted">{{ __('tenders.documents.general_hint') }}</p>
            </div>
            @if ($canUpdate && $canSeeGeneral)
                <button type="button" x-on:click="open" class="btn btn-secondary max-sm:w-full">+ {{ __('tenders.documents.attach') }}</button>
            @endif
            <x-collapse-toggle />
        </div>
        @error('document_uuids')
            <p class="field-error px-4 sm:px-5">{{ $message }}</p>
        @enderror
        @error('document_uuids.*')
            <p class="field-error px-4 sm:px-5">{{ $message }}</p>
        @enderror

        @if (! $canSeeGeneral)
            <p class="card-body text-sm text-ink-muted">{{ trans_choice('tenders.hidden.general_documents', $tender->generalDocuments->count(), ['count' => $tender->generalDocuments->count()]) }}</p>
        @elseif ($tender->generalDocuments->isEmpty())
            <p class="card-body text-sm text-ink-muted">{{ __('tenders.documents.general_empty') }}</p>
        @else
            <table class="rtable rtable-wide">
                <thead>
                    <tr>
                        <th scope="col">{{ __('tenders.documents.columns.document') }}</th>
                        <th scope="col">{{ __('tenders.documents.columns.valid_until') }}</th>
                        <th scope="col">{{ __('tenders.documents.columns.status') }}</th>
                        <th scope="col" class="cell-actions"><span class="sr-only">{{ __('app.actions.row_actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($tender->generalDocuments as $document)
                        @php $status = $document->status($company); @endphp
                        <tr>
                            <td data-label="{{ __('tenders.documents.columns.document') }}">
                                <span class="flex min-w-0 flex-col">
                                    <strong class="font-semibold">{{ $document->name }}</strong>
                                    <span class="text-xs text-ink-muted">{{ $document->type->label() }}</span>
                                </span>
                            </td>
                            <td data-label="{{ __('tenders.documents.columns.valid_until') }}" class="whitespace-nowrap tabular-nums">{{ $document->valid_until?->format(__('app.formats.date')) ?? __('documents.indefinite') }}</td>
                            <td data-label="{{ __('tenders.documents.columns.status') }}">
                                <span class="flex flex-wrap items-center gap-1.5">
                                    <span class="badge {{ $status->badgeClass() }} whitespace-nowrap">{{ $document->statusLabel($company) }}</span>
                                    @if (in_array($document->id, $alertIds, true))
                                        <span class="badge badge-danger whitespace-nowrap">{{ __('tenders.documents.before_session') }}</span>
                                    @endif
                                </span>
                            </td>
                            <td data-label="{{ __('app.actions.row_actions') }}" class="cell-actions">
                                <div class="flex flex-wrap items-center justify-end gap-2 max-lg:justify-start">
                                    <a href="{{ route('documents.download', $document) }}" class="btn btn-secondary">{{ __('tenders.documents.download') }}<span class="sr-only"> {{ $document->name }}</span></a>
                                    @if ($canReplaceGeneral)
                                        <a href="{{ route('documents.edit', $document) }}#file" class="btn btn-secondary">{{ __('documents.replace') }}<span class="sr-only"> {{ $document->name }}</span></a>
                                    @endif
                                    @if ($canUpdate)
                                        <x-confirm-form :action="route('tenders.documents.detach', [$tender, $document])" method="DELETE" :confirm="__('tenders.documents.detach_confirm', ['name' => $document->name])">
                                            <button type="submit" class="btn btn-secondary text-danger-fg">{{ __('tenders.documents.detach') }}<span class="sr-only"> {{ $document->name }}</span></button>
                                        </x-confirm-form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        @if ($canUpdate && $canSeeGeneral)
            <dialog x-ref="dialog" class="drawer-dialog" aria-labelledby="attach-title" x-on:keydown.escape="close">
                <form method="POST" action="{{ route('tenders.documents.attach', $tender) }}" class="flex h-full flex-col">
                    @csrf
                    <div class="flex items-start justify-between gap-3 border-b border-line px-4 py-4 sm:px-5">
                        <div>
                            <h2 id="attach-title" class="section-title">{{ __('tenders.documents.attach') }}</h2>
                            <p class="text-sm text-ink-muted">{{ __('tenders.documents.attach_from') }}</p>
                        </div>
                        <button type="button" x-on:click="close" class="icon-btn" aria-label="{{ __('tenders.documents.close') }}"><x-icon name="close" /></button>
                    </div>
                    <div class="flex min-h-0 flex-1 flex-col gap-3 overflow-y-auto px-4 py-4 sm:px-5">
                        @if ($available->isEmpty())
                            <p class="text-sm text-ink-muted">{{ __('tenders.documents.attach_empty') }}</p>
                        @else
                            <div>
                                <label for="attach-search" class="field-label">{{ __('tenders.documents.attach_search') }}</label>
                                <input id="attach-search" type="search" x-ref="search" x-on:input="filter" class="input" autocomplete="off">
                            </div>
                            <p class="text-sm text-ink-muted" aria-live="polite">{{ __('tenders.documents.attach_selected') }} <span x-text="selected">0</span></p>
                            <ul x-ref="list" class="flex flex-col gap-2">
                                @foreach ($available as $document)
                                    @php $status = $document->status($company); @endphp
                                    <li data-option data-search="{{ $document->name }} {{ $document->type->label() }}">
                                        <label class="flex min-h-touch cursor-pointer items-start gap-3 rounded-md border border-line p-3 has-[:checked]:border-brand-200 has-[:checked]:bg-brand-50/40">
                                            <input type="checkbox" name="document_uuids[]" value="{{ $document->uuid }}" class="checkbox mt-0.5" x-on:change="count">
                                            <span class="flex min-w-0 flex-1 flex-col gap-1">
                                                <span class="font-semibold">{{ $document->name }}</span>
                                                <span class="text-xs text-ink-muted">{{ __('tenders.documents.validity', ['date' => $document->valid_until?->format(__('app.formats.date')) ?? __('documents.indefinite')]) }}</span>
                                                <span class="flex flex-wrap gap-1.5">
                                                    <span class="badge {{ $status->badgeClass() }}">{{ $document->statusLabel($company) }}</span>
                                                    @if ($tender->status === \App\Enums\TenderStatus::Scheduled && $document->expiresBefore($sessionDate))
                                                        <span class="badge badge-danger">{{ __('tenders.documents.before_session') }}</span>
                                                    @endif
                                                </span>
                                            </span>
                                        </label>
                                    </li>
                                @endforeach
                            </ul>
                            <p x-ref="none" class="text-sm text-ink-muted" hidden>{{ __('tenders.documents.attach_none_found') }}</p>
                        @endif
                        <p class="field-hint">{{ __('tenders.documents.attach_hint') }}</p>
                    </div>
                    <div class="flex flex-wrap justify-end gap-2 border-t border-line px-4 py-3 sm:px-5 [&>*]:max-sm:flex-1">
                        <button type="button" x-on:click="close" class="btn btn-secondary">{{ __('app.actions.cancel') }}</button>
                        <button type="submit" class="btn btn-primary" x-bind:disabled="nothingSelected" x-text="submitLabel" @disabled($available->isEmpty())>{{ __('tenders.documents.attach_submit') }}</button>
                    </div>
                </form>
            </dialog>
        @endif
    </section>

    {{-- Documentos específicos deste edital --}}
    <section class="card" data-collapsible x-data="collapsible('documents-specific')" :data-collapsed="isCollapsed()">
        <div class="card-header">
            <h2 class="section-title">{{ __('tenders.documents.specific_title', ['count' => $tender->documents->count()]) }}</h2>
            <x-collapse-toggle />
        </div>

        @if ($tender->documents->isEmpty())
            <p class="card-body text-sm text-ink-muted">{{ __('tenders.documents.specific_empty') }}</p>
        @else
            <table class="rtable rtable-wide">
                <thead>
                    <tr>
                        <th scope="col">{{ __('tenders.documents.columns.file') }}</th>
                        <th scope="col">{{ __('tenders.documents.columns.type') }}</th>
                        <th scope="col">{{ __('tenders.documents.columns.valid_until') }}</th>
                        <th scope="col">{{ __('tenders.documents.sent_at') }}</th>
                        <th scope="col" class="cell-actions"><span class="sr-only">{{ __('app.actions.row_actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($tender->documents as $document)
                        <tr>
                            <td data-label="{{ __('tenders.documents.columns.file') }}">
                                <span class="flex min-w-0 flex-col">
                                    <strong class="font-semibold">{{ $document->name }}</strong>
                                    <span class="break-all text-xs text-ink-muted">{{ $document->original_name }} · {{ $kb($document->size) }}</span>
                                </span>
                            </td>
                            <td data-label="{{ __('tenders.documents.columns.type') }}">{{ $document->type->label() }}</td>
                            <td data-label="{{ __('tenders.documents.columns.valid_until') }}">
                                <span class="flex flex-wrap items-center gap-1.5 whitespace-nowrap tabular-nums">
                                    {{ $document->valid_until?->format(__('app.formats.date')) ?? __('documents.indefinite') }}
                                    @if (in_array($document->id, $alertIds, true))
                                        <span class="badge badge-danger">{{ __('tenders.documents.before_session') }}</span>
                                    @endif
                                </span>
                            </td>
                            <td data-label="{{ __('tenders.documents.sent_at') }}" class="whitespace-nowrap tabular-nums">{{ $document->created_at->copy()->setTimezone($company->timezone())->format(__('app.formats.date')) }}</td>
                            <td data-label="{{ __('app.actions.row_actions') }}" class="cell-actions">
                                <div class="flex flex-wrap items-center justify-end gap-2 max-lg:justify-start">
                                    <a href="{{ route('tenders.documents.download', [$tender, $document]) }}" class="btn btn-secondary">{{ __('tenders.documents.download') }}<span class="sr-only"> {{ $document->name }}</span></a>
                                    @if ($canUpdate)
                                        <x-confirm-form :action="route('tenders.documents.destroy', [$tender, $document])" method="DELETE" :confirm="__('tenders.documents.delete_confirm', ['name' => $document->name])">
                                            <button type="submit" class="btn btn-secondary text-danger-fg">{{ __('app.actions.delete') }}<span class="sr-only"> {{ $document->name }}</span></button>
                                        </x-confirm-form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        @if ($canUpdate)
            <form method="POST" action="{{ route('tenders.documents.store', $tender) }}" enctype="multipart/form-data" class="border-t border-line" novalidate>
                @csrf
                <div class="card-body form-grid">
                    <h3 class="span-full font-semibold">{{ __('tenders.documents.upload_title') }}</h3>
                    <x-form.input name="file" type="file" class="span-full [&_input]:min-h-[5rem] [&_input]:border-dashed [&_input]:py-6" :label="__('tenders.documents.upload_file')" required accept="application/pdf,.pdf" :hint="__('tenders.documents.upload_file_hint')" />
                    <x-form.select name="type" :label="__('tenders.documents.columns.type')" required
                        :options="collect($types)->mapWithKeys(fn ($t) => [$t->value => $t->label()])->all()" :value="old('type', 'notice')" />
                    <x-form.input name="valid_until" type="date" :label="__('tenders.documents.columns.valid_until')" :value="old('valid_until')" min="2000-01-01" max="2099-12-31" :hint="__('documents.fields.valid_until_hint')" />
                    <x-form.input name="name" class="span-full" :label="__('tenders.documents.upload_name')" :value="old('name')" maxlength="190" :hint="__('tenders.documents.upload_name_hint')" />
                    <div class="span-full flex justify-end">
                        <button type="submit" class="btn btn-primary max-sm:w-full">{{ __('tenders.documents.upload_submit') }}</button>
                    </div>
                </div>
            </form>
        @endif
    </section>
</x-layouts.app>
