@props(['title' => null, 'items' => [], 'lockedItems' => [], 'contextLabel' => null, 'contextName' => '', 'menuLabel' => null])
{{--
    Casca das áreas logadas (design/canvas/Main.dc.html), ADR-0009:
    - ≥ 1024 px: menu lateral (232 px) + barra superior.
    - < 1024 px: barra superior móvel + navegação inferior + gaveta.
--}}
@php $user = auth()->user(); @endphp
<x-layouts.base :title="$title">
    <a href="#conteudo" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-md focus:bg-surface focus:px-4 focus:py-2 focus:font-semibold">{{ __('app.nav.skip') }}</a>

    <div x-data="navDrawer" x-on:keydown.escape.window="close" class="min-h-screen lg:flex">
        <x-nav.sidebar :items="$items" :locked-items="$lockedItems" :label="$menuLabel" />

        <div class="flex min-h-screen min-w-0 flex-1 flex-col">
            <x-nav.topbar :user="$user" :context-label="$contextLabel" :context-name="$contextName" />
            <x-nav.mobile-bar :user="$user" :context-name="$contextName" />

            <main id="conteudo" tabindex="-1" class="flex w-full max-w-page flex-1 flex-col gap-5 px-4 pb-8 pt-6 focus:outline-none sm:px-6 lg:px-8 lg:pb-10">
                <x-flash />
                {{ $slot }}
            </main>

            <x-nav.bottom-nav :items="$items" />
        </div>

        <x-nav.drawer :items="$items" :user="$user" :context-name="$contextName" />
    </div>
</x-layouts.base>
