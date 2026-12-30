@php
    use App\Enums\Module;
    $editing = $tender->exists;
    $title = $editing ? __('tenders.edit_title', ['number' => $tender->number]) : __('tenders.new_title');
    $timezone = $company->timezone();
    $local = $tender->session_at ? $tender->localSessionAt($company) : null;

    // Itens: do old() (na ordem do envio, como o Form Request) ou do banco.
    $oldItems = old('items');
    if (is_array($oldItems)) {
        $lockedByUuid = $tender->items->filter->isLocked()->keyBy('uuid');
        $items = [];
        foreach ($oldItems as $row) {
            $row = is_array($row) ? $row : [];
            $row['locked'] = isset($row['uuid']) && $lockedByUuid->has($row['uuid']);
            $items[] = $row;
        }
    } else {
        $items = $tender->items->map(fn ($i) => [
            'uuid' => $i->uuid, 'number' => $i->number, 'product' => $canSeeProducts ? $i->product->uuid : null,
            'quantity' => \App\Support\Money::inputTrim((string) $i->quantity), 'unit' => $i->unit, 'locked' => $i->isLocked(),
            'reference_price' => $i->reference_price === null ? '' : \App\Support\Money::input((string) $i->reference_price),
        ])->all();
        if (! $editing && ! empty($prefillItems)) {
            $items = $prefillItems;
        }
        if (! $editing && $items === []) {
            $items = [['number' => 1, 'product' => null, 'quantity' => null, 'unit' => null]];
        }
    }
    $errorCount = $errors->count();
    // Regra do M1 (SEC1-01): sem "Ver" no outro módulo, o campo não mostra nem aceita escolha.
    $hiddenModules = array_values(array_filter([
        $canSeePublicBodies ? null : __('tenders.hidden.modules_public_bodies'),
        $canSeeProducts ? null : __('tenders.hidden.modules_products'),
    ]));
    $publicBodyOptions = $publicBodies->mapWithKeys(fn ($b) => [$b->uuid => $b->name])->all();
    $savedSession = $local?->format('Y-m-d\TH:i') ?? '';
    $sessionDate = old('session_date', $local?->format('Y-m-d'));
    $sessionTime = old('session_time', $local?->format('H:i'));
    $showPast = $sessionDate && $sessionTime && ($sessionDate.'T'.$sessionTime) <= $nowLocal && ($sessionDate.'T'.$sessionTime) !== $savedSession;
@endphp
<x-layouts.app :title="$title">
    <nav aria-label="{{ __('tenders.title') }}" class="-mb-3 text-sm text-ink-muted">
        <a href="{{ route('tenders.index') }}" class="link link-touch">{{ __('tenders.title') }}</a>
        <span aria-hidden="true"> / </span>
        @if ($editing)
            <a href="{{ route('tenders.show', $tender) }}" class="link link-touch">{{ $tender->number }}</a>
            <span aria-hidden="true"> / </span>
        @endif
        <span aria-current="page">{{ $editing ? __('app.actions.edit') : __('tenders.new_title') }}</span>
    </nav>

    <x-page-header help="tenders_form" :title="$title" :subtitle="__('app.common.required_hint')">
        <x-slot:actions>
            <a href="{{ $editing ? route('tenders.show', $tender) : route('tenders.index') }}" class="btn btn-secondary max-lg:hidden">{{ __('app.actions.cancel') }}</a>
            <button type="submit" form="tender-form" class="btn btn-primary max-lg:hidden">{{ $editing ? __('tenders.save_changes') : __('tenders.save') }}</button>
        </x-slot:actions>
    </x-page-header>

    @if ($errorCount > 0)
        <div class="alert alert-err" role="alert">
            <div>
                <p class="font-semibold">{{ __('tenders.sections.errors_title') }}</p>
                <p>{{ trans_choice('tenders.sections.errors_count', $errorCount, ['count' => $errorCount]) }}</p>
            </div>
        </div>
    @endif

    @if ($hiddenModules !== [])
        <div class="alert alert-warn" role="status">
            <p>{{ __('tenders.hidden.form_notice', ['modules' => implode(__('tenders.hidden.modules_and'), $hiddenModules)]) }}</p>
        </div>
    @endif

    {{-- Cadastro rápido (A01): os modais ficam FORA do formulário do edital (formulário dentro de formulário não existe). --}}
    <div x-data="quickCreate" data-failed="{{ __('tenders.quick.failed') }}">
    <form id="tender-form" method="POST" action="{{ $editing ? route('tenders.update', $tender) : route('tenders.store') }}" class="flex flex-col gap-5" novalidate @unless ($editing) data-draft="tender-create" data-draft-notice="{{ __('app.ux.draft_restored') }}" @endunless>
        @if (! empty($pncpControlNumber))
            <input type="hidden" name="pncp_control_number" value="{{ $pncpControlNumber }}">
        @endif
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <section class="card">
            <div class="card-header">
                <div>
                    <h2 class="section-title">{{ __('tenders.sections.identification') }}</h2>
                    <p class="text-sm text-ink-muted">{{ __('tenders.sections.identification_hint') }}</p>
                </div>
            </div>
            <div class="card-body form-grid">
                <div class="span-full min-w-0">
                    @if ($canSeePublicBodies)
                        <x-form.select name="public_body" :label="__('tenders.fields.public_body')" :required="empty($pncpControlNumber)" :options="$publicBodyOptions"
                            :value="old('public_body', $tender->publicBody?->uuid ?? ($suggestedPublicBody ?? null))" :placeholder="__('tenders.fields.public_body_placeholder')" />
                    @else
                        <p class="field-label">{{ __('tenders.fields.public_body') }}</p>
                        <p class="mt-1.5 text-sm text-ink-muted">{{ __('tenders.hidden.public_body') }}</p>
                        <x-input-error name="public_body" />
                    @endif
                    @if (! empty($pncpBody) && ! $tender->exists && $canSeePublicBodies)
                        @if (! empty($suggestedPublicBody))
                            <p class="field-hint" role="status">{{ __('public_notices.import.body_existing', ['name' => $pncpBody['name']]) }}</p>
                        @else
                            <div class="alert alert-warn mt-2" role="status"><strong>{{ __('public_notices.import.body_new', ['name' => $pncpBody['name']]) }}</strong></div>
                        @endif
                    @endif
                    @if ($canCreatePublicBody && $canSeePublicBodies)
                        <p class="field-hint">{{ __('tenders.fields.public_body_missing') }} <a href="{{ route('public-bodies.create') }}" class="link link-touch" x-on:click="openBody">+ {{ __('tenders.quick.new') }}<span class="sr-only"> {{ __('tenders.quick.body_title') }}</span></a></p>
                    @endif
                </div>

                <x-form.input name="number" :label="__('tenders.fields.number')" :value="old('number', $tender->number)" required maxlength="40" autocomplete="off" :placeholder="__('tenders.fields.number_placeholder')" />
                <x-form.input name="uasg" :label="__('tenders.fields.uasg')" :value="old('uasg', $tender->uasg)" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" autocomplete="off" :hint="__('tenders.fields.uasg_hint')" />
                <x-form.input name="portal" :label="__('tenders.fields.portal')" :value="old('portal', $tender->portal)" maxlength="190" :placeholder="__('tenders.fields.portal_placeholder')" />

                <div class="span-full grid min-w-0 grid-cols-1 gap-4 sm:grid-cols-2 sm:gap-5" x-data="sessionWarning" data-now="{{ $nowLocal }}" data-saved="{{ $savedSession }}">
                    <x-form.input name="session_date" type="date" :label="__('tenders.fields.session_date')" :value="$sessionDate" required min="2000-01-01" max="2099-12-31" x-ref="date" x-on:input="check" x-on:change="check" />
                    <x-form.input name="session_time" type="time" :label="__('tenders.fields.session_time')" :value="$sessionTime" required step="60" x-ref="time" x-on:input="check" x-on:change="check"
                        :hint="$timezone === 'America/Sao_Paulo' ? __('tenders.fields.timezone_brasilia') : __('tenders.fields.timezone_other', ['timezone' => $timezone])" />
                    <div class="alert alert-warn span-full flex-col gap-2 sm:col-span-2" role="status" x-bind:hidden="future" @unless ($showPast) hidden @endunless>
                        <p><strong class="font-semibold">{{ __('tenders.fields.past_session_title') }}</strong> {{ __('tenders.fields.past_session_text') }}</p>
                        <label class="inline-flex min-h-touch items-center gap-2 font-semibold lg:min-h-[2.5rem]">
                            <input type="checkbox" name="confirm_past_session" value="1" class="checkbox" @checked(old('confirm_past_session'))>
                            {{ __('tenders.fields.confirm_past_session') }}
                        </label>
                    </div>
                </div>

                <x-form.textarea name="object" class="span-full" :label="__('tenders.fields.object')" :value="old('object', $tender->object)" maxlength="2000" rows="2" />
                <div class="span-full min-w-0" id="clarification">
                    <x-form.textarea name="clarification" :label="__('tenders.fields.clarification')" :value="old('clarification', $tender->clarification)" maxlength="10000" rows="4" :hint="__('tenders.fields.clarification_hint')" />
                </div>
            </div>
        </section>

        <section class="card" id="items" x-data="tenderItems" data-next="{{ count($items) }}">
            <div class="card-header">
                <div>
                    <h2 class="section-title">{{ __('tenders.sections.items') }}</h2>
                    <p class="text-sm text-ink-muted">{{ __('tenders.sections.items_hint') }}</p>
                </div>
            </div>
            <div class="card-body flex flex-col gap-3">
                <x-input-error name="items" />
                <div class="hidden grid-cols-[5.5rem_minmax(0,1fr)_8rem_8rem_9rem_auto] gap-3 border-b border-line pb-2 text-xs font-semibold uppercase tracking-wide text-ink-muted sm:grid" aria-hidden="true">
                    <span>{{ __('tenders.items.number') }} *</span>
                    <span>{{ __('tenders.items.product') }} *</span>
                    <span>{{ __('tenders.items.quantity') }} *</span>
                    <span>{{ __('tenders.items.unit') }}</span>
                    <span>{{ __('tenders.items.reference_price') }}</span>
                    <span class="w-24"></span>
                </div>
                <ul x-ref="list" class="flex flex-col gap-3 sm:gap-0">
                    @foreach ($items as $i => $item)
                        @include('tenders._item', ['index' => $i, 'item' => $item])
                    @endforeach
                </ul>
                <p x-bind:hidden="filled" @if ($items !== []) hidden @endif class="text-sm text-ink-muted">{{ __('tenders.items.empty') }}</p>
                <template x-ref="template">
                    @include('tenders._item', ['index' => '__INDEX__', 'item' => []])
                </template>
                <div class="flex flex-wrap items-center gap-3">
                    @if ($canSeeProducts)
                        <button type="button" x-on:click="add" class="btn btn-secondary border-dashed max-sm:w-full">+ {{ __('tenders.items.add') }}</button>
                    @endif
                </div>
                <p class="field-hint">{{ __('tenders.items.unit_hint') }}</p>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h2 class="section-title">{{ __('tenders.sections.documents') }}</h2></div>
            <div class="card-body">
                <p class="text-sm text-ink-muted">{{ __('tenders.sections.documents_hint') }}</p>
                @if ($editing)
                    <a href="{{ route('tenders.documents.index', $tender) }}" class="link link-touch mt-2 text-sm">{{ __('tenders.nav.documents') }}</a>
                @endif
            </div>
        </section>

        <x-form-actions>
            <a href="{{ $editing ? route('tenders.show', $tender) : route('tenders.index') }}" class="btn btn-secondary">{{ __('app.actions.cancel') }}</a>
            <button type="submit" class="btn btn-primary">{{ $editing ? __('tenders.save_changes') : __('tenders.save') }}</button>
        </x-form-actions>
    </form>
    @if (($canCreatePublicBody && $canSeePublicBodies) || ($canCreateProduct && $canSeeProducts))
        @include('tenders._quick-create')
    @endif
    </div>
</x-layouts.app>
