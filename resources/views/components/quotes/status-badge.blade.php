@props(['quote'])
{{-- Selo do status do orçamento (token de status, nunca brand). --}}
<span {{ $attributes->merge(['class' => 'badge '.$quote->status->badgeClass().' justify-self-start whitespace-nowrap']) }}>{{ $quote->status->label() }}</span>
