@props(['user', 'contextLabel' => null, 'contextName' => ''])
{{-- Barra superior do desktop (≥ 1024). Busca global e notificações ficam para o M6 (P11). --}}
<header class="hidden items-center gap-4 border-b border-line bg-surface px-8 py-2.5 lg:flex">
    {{-- QA-05: nome longo quebra linha em vez de ser cortado (ADR-0009, sem perda de informação). --}}
    <div class="flex min-w-0 flex-1 items-baseline gap-2.5">
        @if ($contextLabel)
            <span class="shrink-0 text-xs text-ink-muted">{{ $contextLabel }}</span>
        @endif
        <strong class="min-w-0 break-words text-[0.84375rem] font-semibold leading-snug text-ink">{{ $contextName }}</strong>
    </div>

    <form method="get" action="{{ route('search.index') }}" role="search" class="ml-auto flex w-72 shrink-0 items-center gap-2 xl:w-96">
        <label for="topbar-search" class="sr-only">{{ __('search.placeholder') }}</label>
        <input id="topbar-search" type="search" name="q" class="input min-h-0 py-1.5 text-sm" placeholder="{{ __('search.placeholder') }}">
    </form>

    <div x-data="userMenu" x-on:keydown.escape.window="close" x-on:click.outside="close" class="relative shrink-0">
        <button type="button" x-ref="trigger" x-on:click="toggle" x-bind:aria-expanded="expanded" aria-expanded="false" aria-haspopup="true" aria-controls="menu-conta"
                class="flex min-h-touch items-center gap-2.5 rounded-lg border border-line bg-surface py-1.5 pl-1.5 pr-2.5 hover:bg-surface-alt">
            <span class="avatar h-[1.875rem] w-[1.875rem]" aria-hidden="true">{{ $user->initials() }}</span>
            <span class="flex max-w-[15rem] flex-col items-start text-left leading-tight">
                <span class="break-words text-[0.8125rem] font-semibold text-ink">{{ $user->name }}</span>
                <span class="text-[0.71875rem] text-ink-muted">{{ $user->roleLabel() }}</span>
            </span>
            <x-icon name="chevron-down" :size="14" class="text-ink-muted" />
        </button>

        <div id="menu-conta" hidden x-bind:hidden="closed" class="absolute right-0 top-full z-30 mt-2 w-60 rounded-lg border border-line bg-surface p-2 shadow-menu">
            <p class="truncate px-3 pb-2 pt-1 text-xs text-ink-muted">{{ $user->email }}</p>
            @unless ($user->isPlatformAdmin())
                <a href="{{ route('account.alerts.edit') }}" class="nav-item w-full">
                    <x-icon name="quotes" />
                    {{ __('app.nav.my_alerts') }}
                </a>
            @endunless
            <a href="{{ route('password.change') }}" class="nav-item w-full">
                <x-icon name="settings" />
                {{ __('app.nav.my_password') }}
            </a>
            <a href="{{ route('account.two-factor.show') }}" class="nav-item w-full">
                <x-icon name="shield" />
                {{ __('two_factor.title') }}
            </a>
            <a href="{{ route('legal.terms') }}" class="nav-item w-full">
                <x-icon name="documents" />
                {{ __('legal.nav') }}
            </a>
            <x-nav.theme-switch />
            <hr class="my-1 border-line">
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="nav-item w-full">
                    <x-icon name="logout" />
                    {{ __('app.nav.logout') }}
                </button>
            </form>
        </div>
    </div>
</header>
