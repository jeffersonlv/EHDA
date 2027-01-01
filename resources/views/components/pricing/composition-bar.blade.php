@props(['result' => null])
{{-- Composição do valor final (custo, frete, tributo, margem). Largura em degraus de 5% por classe (sem JS);
     com JS o priceCalculator.paint() ajusta pelo CSSOM (a CSP style-src 'self' não aceita atributo style). --}}
@php
    $steps = ['w-0', 'w-[5%]', 'w-[10%]', 'w-[15%]', 'w-[20%]', 'w-[25%]', 'w-[30%]', 'w-[35%]', 'w-[40%]', 'w-[45%]', 'w-[50%]', 'w-[55%]', 'w-[60%]', 'w-[65%]', 'w-[70%]', 'w-[75%]', 'w-[80%]', 'w-[85%]', 'w-[90%]', 'w-[95%]', 'w-full'];
    // Fatias da barra = parte ÷ valor final, tudo em totais na quantidade (o frete já é total).
    $q = $result?->input->quantityMilli;
    $width = fn (?float $share) => $share === null ? 'w-0' : $steps[max(0, min(20, (int) round($share * 20)))];
    $perUnit = fn (?int $cents) => $result === null || $cents === null ? null : $cents / $result->finalCents;
    $i = $result?->input;
@endphp
<div class="flex h-3 w-full overflow-hidden rounded-full bg-surface-alt" role="img" aria-label="{{ __('price_simulations.composition') }}">
    <span x-ref="barCost" class="{{ $width($perUnit($i?->costCents)) }} h-full bg-brand-link"></span>
    <span x-ref="barFreight" class="{{ $width($result === null ? null : $i->freightCents * 1000 / ($q * $result->finalCents)) }} h-full bg-brand-500"></span>
    <span x-ref="barTax" class="{{ $width($perUnit($result?->taxAtFinalCents)) }} h-full bg-warning-border"></span>
    <span x-ref="barMargin" class="{{ $width($perUnit($result?->marginAtFinalCents)) }} h-full bg-success-border"></span>
</div>
