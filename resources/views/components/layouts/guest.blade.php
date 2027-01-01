@props(['title' => null])
{{-- Login dividido (design/canvas/Login.dc.html): painel escuro da marca + formulário.
     Celular/tablet: painel compacto em cima, formulário abaixo. Desktop (≥ 1024): duas colunas. --}}
<x-layouts.base :title="$title">
    <div class="flex min-h-screen flex-col lg:flex-row">
        <section class="flex flex-col justify-between gap-8 bg-panel px-4 py-7 text-on-dark sm:px-6 sm:py-8 lg:min-h-screen lg:w-[42%] lg:min-w-[420px] lg:max-w-[640px] lg:gap-10 lg:p-14">
            <x-logo size="lg" inverse />
            <div class="flex max-w-[460px] flex-col gap-3 lg:gap-4">
                <p class="font-display text-[1.375rem] font-semibold leading-tight sm:text-2xl lg:text-[2.125rem] lg:leading-[1.15]">{{ __('app.auth.brand_headline') }}</p>
                <p class="text-sm leading-relaxed text-on-dark-soft lg:text-[0.9375rem]">{{ __('app.auth.brand_text') }}</p>
            </div>
            <p class="text-xs text-on-dark-muted">{{ __('app.layout.copyright', ['year' => now()->year]) }}</p>
        </section>

        <main id="conteudo" class="flex flex-1 justify-center px-4 py-10 sm:px-6 sm:py-12 lg:items-center lg:px-8">
            <div class="w-full max-w-[400px]">
                <x-flash />
                {{ $slot }}
            </div>
        </main>
    </div>
</x-layouts.base>
