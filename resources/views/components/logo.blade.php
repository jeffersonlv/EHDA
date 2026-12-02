@props(['size' => 'md', 'inverse' => false])
{{-- Marca: logo circular do EHDA (design/brand/, enviado pelo cliente em 02/12/2026) + "EHDA" em Space Grotesk 700.
     O texto ao lado garante leitura nos tamanhos pequenos, onde as letras do círculo ficam miúdas. --}}
@php
    $img = $size === 'lg' ? 'h-14 w-14 lg:h-20 lg:w-20' : 'h-9 w-9';
    $text = $size === 'lg' ? 'text-[1.375rem]' : 'text-lg';
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2.5']) }}>
    <img src="{{ asset('images/ehda-logo-64.png') }}" srcset="{{ asset('images/ehda-logo-64.png') }} 1x, {{ asset('images/ehda-logo-256.png') }} 2x"
         alt="" aria-hidden="true" width="64" height="64" @class(['shrink-0 rounded-full', $img])>
    <span @class(['font-display font-bold leading-none tracking-[0.02em]', $text, 'text-on-dark' => $inverse, 'text-ink' => ! $inverse])>{{ __('app.name') }}</span>
</span>
