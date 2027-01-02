{{-- Termos de Uso e Política de Privacidade (ADR-0026): página pública, com ou sem login. --}}
<x-layouts.base :title="$document['title']">
    <header class="border-b border-line bg-surface">
        <div class="mx-auto flex max-w-3xl flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-6">
            <x-logo />
            <a href="{{ route('home') }}" class="link link-touch text-sm">{{ auth()->check() ? __('legal.back') : __('legal.back_login') }}</a>
        </div>
    </header>

    <main id="conteudo" class="mx-auto flex max-w-3xl flex-col gap-7 px-4 py-8 sm:px-6 lg:py-10">
        <div>
            <h1 class="page-title">{{ $document['title'] }}</h1>
            <p class="page-subtitle">{{ __('legal.version', ['version' => config('legal.version'), 'date' => \Carbon\CarbonImmutable::parse(config('legal.effective_date'))->format('d/m/Y')]) }}</p>
        </div>

        @foreach ($document['sections'] as $section)
            <section class="flex flex-col gap-3 text-[0.9375rem] leading-relaxed text-ink">
                <h2 class="section-title">{{ $loop->iteration }}. {{ $section['title'] }}</h2>
                @foreach ($section['paragraphs'] ?? [] as $paragraph)
                    <p>{{ $paragraph }}</p>
                @endforeach
                @isset($section['items'])
                    <ul class="flex list-disc flex-col gap-1.5 pl-5">
                        @foreach ($section['items'] as $item)
                            <li>{{ $item }}</li>
                        @endforeach
                    </ul>
                @endisset
                @isset($section['closing'])
                    <p>{{ $section['closing'] }}</p>
                @endisset
            </section>
        @endforeach

        <p class="border-t border-line pt-5 text-sm text-ink-muted">
            {{ __('legal.see_also') }}
            <a href="{{ $otherUrl }}" class="link link-touch">{{ $otherTitle }}</a>
        </p>
    </main>
</x-layouts.base>
