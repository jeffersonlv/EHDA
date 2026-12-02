@props(['verdict' => null])
{{-- Selo do veredito (tokens de status): Compensa / Não compensa / Sem veredito (null). --}}
<span {{ $attributes->merge(['class' => 'badge '.($verdict?->badgeClass() ?? 'badge-neutral').' justify-self-start']) }}>{{ $verdict?->label() ?? __('price_simulations.no_verdict') }}</span>
