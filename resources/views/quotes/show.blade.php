@php
    use App\Enums\Module;
    use App\Support\Money;
    $answered = $quote->isAnswered();
    $waiting = $quote->waitingDays($company);
    $errorCount = $errors->count();
    $today = $company->today()->toDateString();
    $editable = $canUpdate;
    $quantity = \App\Models\TenderItem::formatQuantity((string) $quote->reference_quantity);
    $contactLine = $quote->contact ? collect([$quote->contact->name, $quote->contact->displayPhone(), $quote->contact->email])->filter()->implode(' · ') : null;
    $mailto = null;
    if (! $answered && $see->suppliers && $quote->contact?->email) {
        $subject = __('quotes.mailto.subject', ['product' => $quote->product->name, 'code' => $quote->code()]);
        $body = __('quotes.mailto.body', ['name' => $quote->contact->name, 'product' => $quote->product->name, 'quantity' => $quantity, 'unit' => $quote->unit, 'company' => auth()->user()->company->name]);
        $mailto = 'mailto:'.rawurlencode($quote->contact->email).'?subject='.rawurlencode($subject).'&body='.rawurlencode($body);
    }
@endphp
<x-layouts.app :title="$quote->code()">
    <nav aria-label="{{ __('quotes.title') }}" class="-mb-3 text-sm text-ink-muted">
        <a href="{{ route('quotes.index') }}" class="link link-touch">{{ __('quotes.title') }}</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">{{ $quote->code() }}</span>
    </nav>

    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="flex min-w-0 flex-col gap-1.5">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5">
                <h1 class="page-title">{{ $quote->code() }}</h1>
                <x-page-help page="quotes_show" />
                <x-quotes.status-badge :quote="$quote" />
            </div>
            <p class="text-sm text-ink-soft">{{ $answered ? __('quotes.show.subtitle_answered') : ($editable ? __('quotes.show.subtitle') : __('quotes.show.subtitle_readonly')) }}</p>
        </div>
        @if ($mailto)
            <div class="flex w-full flex-wrap gap-2 sm:w-auto [&>*]:flex-auto sm:[&>*]:flex-none">
                <a href="{{ $mailto }}" class="btn btn-secondary">{{ __('quotes.show.send_mail') }}</a>
            </div>
        @endif
    </div>

    @if (! $editable)
        <p class="alert alert-warn" role="status">{{ __('app.common.read_only') }}</p>
    @endif

    @if ($errorCount > 0)
        <div class="alert alert-err" role="alert">
            <div>
                <p class="font-semibold">{{ __('quotes.sections.errors_title') }}</p>
                <p>{{ trans_choice('quotes.sections.errors_count', $errorCount, ['count' => $errorCount]) }}</p>
                @error('file')<p>{{ $message }} {{ __('quotes.show.file_again') }}</p>@enderror
            </div>
        </div>
    @endif

    <div class="grid min-w-0 grid-cols-1 gap-5 lg:grid-cols-[minmax(0,1fr)_21rem]">
        <div class="flex min-w-0 flex-col gap-5">
            <section class="card">
                <div class="card-header">
                    <h2 class="section-title">{{ __('quotes.sections.request') }}</h2>
                </div>
                <dl class="card-body grid min-w-0 grid-cols-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                    <div class="min-w-0"><dt class="field-label">{{ __('quotes.show.code') }}</dt><dd class="mt-1">{{ $quote->code() }}</dd></div>
                    <div class="min-w-0"><dt class="field-label">{{ __('quotes.fields.product') }}</dt><dd class="mt-1 [overflow-wrap:anywhere]">
                        @if ($see->products)
                            <a href="{{ route('products.edit', $quote->product) }}" class="link">{{ $quote->product->name }}</a>
                        @else
                            {{ $quote->product->name }}
                        @endif
                    </dd></div>
                    <div class="min-w-0"><dt class="field-label">{{ __('quotes.fields.supplier') }}</dt><dd class="mt-1 [overflow-wrap:anywhere]">
                        @if ($see->suppliers)
                            <a href="{{ route('suppliers.show', $quote->supplier) }}" class="link">{{ $quote->supplier->name }}</a>
                        @else
                            {{ $quote->supplier->name }}
                        @endif
                    </dd></div>
                    @if ($see->suppliers)
                        <div class="min-w-0"><dt class="field-label">{{ __('quotes.fields.contact') }}</dt><dd class="mt-1 [overflow-wrap:anywhere]">{{ $contactLine ?? __('app.common.none') }}</dd></div>
                    @endif
                    <div class="min-w-0"><dt class="field-label">{{ __('quotes.fields.requested_at') }}</dt><dd class="mt-1">{{ $quote->requested_at->format(__('app.formats.date')) }}@if ($quote->requester) <span class="text-ink-muted">· {{ $quote->requester->name }}</span>@endif</dd></div>
                    @if ($see->tenders)
                        <div class="min-w-0"><dt class="field-label">{{ __('quotes.fields.tender_item') }}</dt><dd class="mt-1">
                            @if ($quote->tenderItem)
                                <a href="{{ route('tenders.show', $quote->tenderItem->tender) }}" class="link">{{ __('quotes.tender_item', ['tender' => $quote->tenderItem->tender->number, 'item' => $quote->tenderItem->number]) }}</a>
                            @else
                                {{ __('app.common.none') }}
                            @endif
                        </dd></div>
                    @endif
                    <div class="min-w-0"><dt class="field-label">{{ __('quotes.fields.reference_quantity') }}</dt><dd class="mt-1">{{ $quantity }} {{ $quote->unit }}</dd></div>
                    <div class="min-w-0"><dt class="field-label">{{ __('quotes.show.targets') }}</dt><dd class="mt-1">
                        @php
                            $targets = array_filter([
                                $quote->target_price !== null ? __('quotes.show.target_price', ['value' => Money::format(Money::toCents((string) $quote->target_price))]) : null,
                                $quote->target_lead_time_days !== null ? __('quotes.show.target_lead', ['count' => $quote->target_lead_time_days]) : null,
                                $quote->target_freight !== null ? __('quotes.show.target_freight', ['value' => Money::format(Money::toCents((string) $quote->target_freight))]) : null,
                            ]);
                        @endphp
                        {{ $targets === [] ? __('quotes.show.no_targets') : implode(' · ', $targets) }}
                    </dd></div>
                    @if ($waiting !== null)
                        <div class="min-w-0"><dt class="field-label">{{ __('quotes.columns.status') }}</dt><dd class="mt-1">{{ $waiting === 0 ? __('quotes.since_today') : trans_choice('quotes.waiting_days', $waiting, ['count' => $waiting]) }}</dd></div>
                    @endif
                </dl>
            </section>

            <form method="POST" action="{{ route('quotes.answer', $quote) }}" enctype="multipart/form-data" class="flex flex-col gap-5" novalidate>
                @csrf
                @method('PUT')

                <section class="card">
                    <div class="card-header">
                        <div>
                            <h2 class="section-title">{{ __('quotes.sections.answer') }}</h2>
                            <p class="text-sm text-ink-muted">{{ $answered ? __('quotes.sections.answer_hint_answered') : __('quotes.sections.answer_hint') }}</p>
                        </div>
                    </div>
                    <div class="card-body form-grid">
                        <x-form.input name="price" :label="__('quotes.fields.price')" :value="old('price', Money::input($quote->price === null ? null : (string) $quote->price))" required inputmode="decimal" autocomplete="off" placeholder="11,80" :disabled="! $editable" />
                        <x-form.input name="lead_time_days" type="number" :label="__('quotes.fields.lead_time')" :value="old('lead_time_days', $quote->lead_time_days)" required min="0" max="3650" inputmode="numeric" :disabled="! $editable" />
                        <x-form.input name="freight" :label="__('quotes.fields.freight')" :value="old('freight', Money::input($quote->freight === null ? null : (string) $quote->freight))" inputmode="decimal" autocomplete="off" placeholder="0,00" :hint="__('quotes.fields.freight_hint')" :disabled="! $editable" />
                        <x-form.input name="tax_pct" :label="__('quotes.fields.tax')" :value="old('tax_pct', Money::input($quote->tax_pct === null ? null : (string) $quote->tax_pct))" inputmode="decimal" autocomplete="off" placeholder="12" :disabled="! $editable" />
                        <x-form.input name="answered_at" type="date" :label="__('quotes.fields.answered_at')" :value="old('answered_at', $quote->answered_at?->toDateString() ?? $today)" required :min="$quote->requested_at->toDateString()" :max="$today" :disabled="! $editable" />
                        <x-form.input name="valid_until" type="date" :label="__('quotes.fields.valid_until')" :value="old('valid_until', $quote->valid_until?->toDateString())" max="2099-12-31" :hint="__('quotes.fields.optional')" :disabled="! $editable" />
                    </div>
                </section>

                <section class="card">
                    <div class="card-header">
                        <h2 class="section-title">{{ __('quotes.sections.datasheet') }}</h2>
                    </div>
                    <div class="card-body flex min-w-0 flex-col gap-4" id="file">
                        @if ($quote->hasAttachment())
                            <div class="min-w-0">
                                <p class="field-label">{{ __('quotes.show.current_file') }}</p>
                                <p class="mt-1.5 text-sm">
                                    <a href="{{ route('quotes.attachment', $quote) }}" class="link link-touch [overflow-wrap:anywhere]">{{ $quote->datasheet_original_name }}</a>
                                    <span class="text-ink-muted">· {{ number_format($quote->datasheet_size / 1024, 0, ',', '.') }} KB</span>
                                </p>
                                @if ($editable)
                                    <label class="mt-2 inline-flex min-h-touch items-center gap-2 text-sm lg:min-h-[2.5rem]">
                                        <input type="checkbox" class="checkbox" name="remove_attachment" value="1" @checked(old('remove_attachment'))>
                                        {{ __('quotes.show.remove_file') }}
                                    </label>
                                @endif
                            </div>
                        @endif
                        @if ($editable)
                            <x-form.input name="file" type="file" :label="$quote->hasAttachment() ? __('quotes.show.replace_file') : __('quotes.fields.datasheet')" accept="application/pdf,.pdf"
                                :hint="__('quotes.fields.datasheet_hint')" class="[&_input]:py-2.5" />
                        @elseif (! $quote->hasAttachment())
                            <p class="text-sm text-ink-muted">{{ __('quotes.show.no_file') }}</p>
                        @endif
                    </div>
                </section>

                @if ($editable)
                    <x-form-actions>
                        <a href="{{ route('quotes.index') }}" class="btn btn-secondary">{{ __('app.actions.cancel') }}</a>
                        <button type="submit" class="btn btn-primary">{{ $answered ? __('quotes.show.save_changes') : __('quotes.show.save') }}</button>
                    </x-form-actions>
                @else
                    <x-form-actions>
                        <a href="{{ route('quotes.index') }}" class="btn btn-secondary">{{ __('app.actions.back') }}</a>
                    </x-form-actions>
                @endif
            </form>

            @canModule(Module::Quotes, 'delete')
                <x-confirm-form :action="route('quotes.destroy', $quote)" method="DELETE" :confirm="__('quotes.confirm_delete', ['code' => $quote->code()])" class="flex justify-end">
                    <button type="submit" class="btn btn-secondary text-danger-fg max-sm:w-full">{{ __('app.actions.delete') }}<span class="sr-only"> {{ $quote->code() }}</span></button>
                </x-confirm-form>
            @endcanModule
        </div>

        <aside class="flex min-w-0 flex-col gap-5 lg:order-last">
            <section class="card">
                <div class="card-header">
                    <h2 class="section-title">{{ __('quotes.sections.preview') }}</h2>
                </div>
                @if ($preview === null)
                    <p class="card-body text-sm text-ink-muted">{{ __('quotes.preview.empty') }}</p>
                @else
                    <dl class="card-body flex flex-col gap-3 text-sm">
                        @if ($preview['vs_target'])
                            @php $vs = $preview['vs_target']; @endphp
                            <div class="min-w-0"><dt class="field-label">{{ __('quotes.preview.vs_target') }}</dt><dd class="mt-1">{{ ($vs['cents'] > 0 ? '+' : '').number_format($vs['pct'], 1, ',', '.') }}% ({{ ($vs['cents'] > 0 ? '+' : ($vs['cents'] < 0 ? '-' : '')).Money::format(abs($vs['cents'])) }})</dd></div>
                        @endif
                        <div class="min-w-0"><dt class="field-label">{{ __('quotes.preview.best') }}</dt><dd class="mt-1 [overflow-wrap:anywhere]">
                            {{ $preview['best'] ? Money::format($preview['best']['price']).' · '.$preview['best']['supplier'] : __('quotes.preview.no_other') }}
                        </dd></div>
                        <div class="min-w-0"><dt class="field-label">{{ __('quotes.preview.total', ['quantity' => $quantity, 'unit' => $quote->unit]) }}</dt><dd class="mt-1 font-semibold">{{ $preview['total'] === null ? __('app.common.none') : Money::format($preview['total']) }}@if ($quote->freight === null) <span class="block text-xs font-normal text-ink-muted">{{ __('quotes.compare.freight_missing') }}</span>@endif</dd></div>
                    </dl>
                @endif
                <div class="flex flex-wrap gap-2 border-t border-line p-4 sm:px-5">
                    <a href="{{ route('quotes.compare', $compareParams) }}" class="btn btn-secondary max-sm:flex-1">{{ __('quotes.show.see_compare') }}</a>
                    @if ($answered && $see->canSimulate())
                        <a href="{{ route('price-simulations.index', ['quote' => $quote->uuid]) }}" class="btn btn-secondary max-sm:flex-1">{{ __('quotes.show.simulate') }}</a>
                    @endif
                </div>
            </section>
        </aside>
    </div>
</x-layouts.app>
