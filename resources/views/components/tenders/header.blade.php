@props(['tender', 'company', 'informed' => 0, 'active' => 'data'])
@php
    use App\Enums\Module;
    use App\Enums\TenderStatus;
    use App\Services\Permissions\PermissionResolver;
    use Illuminate\Support\Facades\Route;
    $local = $tender->localSessionAt($company);
    // Regra do M1 (SEC1-01): nome/UASG do órgão só com "Ver" em Órgãos.
    $canSeePublicBody = app(PermissionResolver::class)->allows(auth()->user(), Module::PublicBodies);
    $subtitle = array_filter([
        $canSeePublicBody ? $tender->publicBody->name : null,
        $tender->object,
    ]);
    $itemsCount = $tender->items->count();
    // Ajuda (ícone "i") da aba atual do edital.
    $helpPage = ['data' => 'tenders_show', 'documents' => 'tenders_documents', 'clarifications' => 'tenders_clarifications', 'result' => 'post_sale_result', 'post-sale' => 'post_sale_note'][$active] ?? 'tenders_show';
    // M5: o botão exige a rota e o poder de informar resultado (Ver em Editais + Editar em "Resultado e pós-venda").
    $canResult = Route::has('tenders.results.edit') && auth()->user()->can('updateResult', $tender);
@endphp
{{-- Cabeçalho comum do detalhe do edital (EditalDetalhe/Documentos/Esclarecimentos). --}}
<nav aria-label="{{ __('tenders.title') }}" class="-mb-3 text-sm text-ink-muted">
    <a href="{{ route('tenders.index') }}" class="link link-touch">{{ __('tenders.title') }}</a>
    <span aria-hidden="true"> / </span>
    <span aria-current="page">{{ $tender->number }}</span>
</nav>

<div class="flex flex-wrap items-start justify-between gap-4">
    <div class="flex min-w-0 flex-col gap-1.5">
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5">
            <h1 class="page-title">{{ __('tenders.header.title', ['number' => $tender->number, 'uasg' => $tender->uasg]) }}</h1>
            <x-page-help :page="$helpPage" />
            <x-tenders.status-badge :tender="$tender" />
            <span class="text-sm text-ink-muted">{{ __('tenders.summary.informed_of', ['informed' => $informed, 'total' => $itemsCount]) }}</span>
        </div>
        @if ($subtitle !== [])
            <p class="text-sm text-ink-soft">{{ implode(' · ', $subtitle) }}</p>
        @endif
    </div>
    @if (auth()->user()->can('update', $tender) || auth()->user()->can('delete', $tender) || $canResult)
        <div class="flex w-full flex-wrap gap-2 sm:w-auto [&>*]:flex-auto sm:[&>*]:flex-none">
            @canModule(Module::Tenders, 'update')
                <a href="{{ route('tenders.edit', $tender) }}" class="btn btn-secondary">{{ __('app.actions.edit') }}<span class="sr-only"> {{ $tender->number }}</span></a>
            @endcanModule
            @canModule(Module::Tenders, 'delete')
                @php
                    $specificCount = $tender->relationLoaded('documents') ? $tender->documents->count() : $tender->documents()->count();
                @endphp
                <x-confirm-form :action="route('tenders.destroy', $tender)" method="DELETE" :confirm="__('tenders.confirm_delete', [
                    'number' => $tender->number,
                    'items' => trans_choice('tenders.confirm_delete_items', $itemsCount, ['count' => $itemsCount]),
                    'documents' => trans_choice('tenders.confirm_delete_documents', $specificCount, ['count' => $specificCount]),
                ])">
                    <button type="submit" class="btn btn-secondary w-full text-danger-fg">{{ __('app.actions.delete') }}<span class="sr-only"> {{ $tender->number }}</span></button>
                </x-confirm-form>
            @endcanModule
            @if ($canResult)
                <a href="{{ route('tenders.results.edit', $tender) }}" class="btn btn-primary">{{ __('tenders.header.inform_result') }}</a>
            @endif
        </div>
    @endif
</div>

@if ($tender->status === TenderStatus::Pending)
    <div class="alert alert-warn flex-wrap items-center justify-between" role="status">
        <div>
            <p class="font-semibold">{{ __('tenders.header.pending_title', ['date' => $local->format(__('app.formats.date')), 'time' => $local->format('H:i')]) }}</p>
            <p>{{ __('tenders.header.pending_text') }}</p>
        </div>
        @if ($canResult)
            <a href="{{ route('tenders.results.edit', $tender) }}" class="btn btn-primary">{{ __('tenders.header.inform_result') }}</a>
        @endif
    </div>
@endif

<x-tenders.tabs :tender="$tender" :active="$active" />
