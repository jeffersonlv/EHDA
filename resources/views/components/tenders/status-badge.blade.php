@props(['tender'])
{{-- Selo do status (token de status, nunca brand); "Impugnado" quando todos os itens estão challenged (P3). --}}
<span {{ $attributes->merge(['class' => 'badge '.($tender->isChallenged() ? 'badge-danger' : $tender->status->badgeClass()).' justify-self-start whitespace-nowrap']) }}>{{ $tender->statusLabel() }}</span>
