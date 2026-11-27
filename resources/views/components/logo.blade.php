@props(['size' => 'md', 'inverse' => false])
{{-- Marca: quadrado com "E" + "EHDA" em Space Grotesk 700 (protótipo). --}}
@php
    $box = $size === 'lg' ? 'h-9 w-9 rounded-lg text-base' : 'h-7 w-7 rounded-md text-[0.8125rem]';
    $text = $size === 'lg' ? 'text-[1.375rem]' : 'text-lg';
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2.5']) }}>
    <span aria-hidden="true" @class(['grid place-items-center font-display font-bold', $box, 'bg-surface text-ink' => $inverse, 'bg-ink text-on-dark' => ! $inverse])>E</span>
    <span @class(['font-display font-bold leading-none tracking-[0.02em]', $text, 'text-on-dark' => $inverse, 'text-ink' => ! $inverse])>{{ __('app.name') }}</span>
</span>
