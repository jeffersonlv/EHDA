@props(['tender', 'active' => 'data'])
@php
    $documentsCount = ($tender->relationLoaded('documents') && $tender->relationLoaded('generalDocuments'))
        ? $tender->documents->count() + $tender->generalDocuments->count()
        : $tender->documents()->count() + $tender->generalDocuments()->count();
    $tabs = [
        'data' => [route('tenders.show', $tender), __('tenders.nav.data'), null],
        'documents' => [route('tenders.documents.index', $tender), __('tenders.nav.documents'), $documentsCount],
        'clarifications' => [route('tenders.clarifications', $tender), __('tenders.nav.clarifications'), null],
    ];
    // Resultado e Pós-venda (M5) aparecem quando as rotas existirem (D9).
@endphp
<nav class="tabs" aria-label="{{ __('tenders.nav.label') }}">
    @foreach ($tabs as $key => [$url, $label, $count])
        <a href="{{ $url }}" class="tab" @if ($key === $active) aria-current="page" @endif>
            {{ $label }}
            @if ($count !== null)
                <span class="pill-count">{{ $count }}</span>
            @endif
        </a>
    @endforeach
</nav>
