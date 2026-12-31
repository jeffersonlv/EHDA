@props(['user', 'contextName' => ''])
{{-- Barra superior do celular/tablet (< 1024). Busca e notificações ficam para o M6 (P11). --}}
<header class="sticky top-0 z-20 flex flex-col gap-2 border-b border-line bg-surface px-4 pb-2.5 pt-2 sm:px-6 lg:hidden">
    <div class="flex items-center gap-2">
        <button type="button" class="icon-btn" x-on:click="toggle" x-bind:aria-expanded="expanded" aria-expanded="false" aria-controls="gaveta" aria-label="{{ __('app.nav.open_menu') }}">
            <x-icon name="menu" :size="18" />
        </button>
        <a href="{{ route('search.index') }}" class="icon-btn" aria-label="{{ __('search.title') }}">
            <x-icon name="search" :size="18" />
        </a>
        <a href="{{ $user->homeRoute() }}" class="mr-auto flex min-h-touch items-center rounded-md pl-1">
            <x-logo />
        </a>
        <button type="button" class="grid h-11 w-11 shrink-0 place-items-center rounded-full" x-on:click="toggle" x-bind:aria-expanded="expanded" aria-expanded="false" aria-controls="gaveta"
                aria-label="{{ __('app.nav.account', ['name' => $user->name]) }}">
            <span class="avatar h-[2.125rem] w-[2.125rem]" aria-hidden="true">{{ $user->initials() }}</span>
        </button>
    </div>
    <div class="flex flex-wrap justify-between gap-x-3 gap-y-0.5 text-xs text-ink-muted">
        <strong class="min-w-0 font-semibold text-ink">{{ $contextName }}</strong>
        <span class="min-w-0">{{ $user->name }} · {{ $user->roleLabel() }}</span>
    </div>
</header>
