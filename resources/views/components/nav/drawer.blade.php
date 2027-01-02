@props(['items', 'user', 'contextName' => ''])
{{-- Gaveta (< 1024): usuário, empresa, todos os itens do menu e "Sair". Fecha no Esc, no botão e no fundo. --}}
<div id="gaveta" hidden x-bind:hidden="closed" class="fixed inset-0 z-40 lg:hidden">
    <div class="absolute inset-0 bg-scrim/40" x-on:click="close" aria-hidden="true"></div>
    <div role="dialog" aria-modal="true" aria-label="{{ __('app.nav.menu') }}"
         class="absolute inset-y-0 left-0 flex w-[min(20rem,88vw)] flex-col gap-4 overflow-y-auto bg-surface p-4 shadow-menu">
        <div class="flex items-center justify-between">
            <x-logo />
            <button type="button" x-ref="drawerClose" x-on:click="close" class="grid h-11 w-11 place-items-center rounded-lg text-ink-muted hover:bg-surface-alt" aria-label="{{ __('app.nav.close_menu') }}">
                <x-icon name="close" :size="20" />
            </button>
        </div>

        <div class="flex items-center gap-3 rounded-lg border border-line p-3">
            <span class="avatar h-9 w-9" aria-hidden="true">{{ $user->initials() }}</span>
            <div class="flex min-w-0 flex-col gap-0.5">
                <strong class="text-[0.84375rem]">{{ $user->name }} · {{ $user->roleLabel() }}</strong>
                <span class="text-xs text-ink-muted">{{ $contextName }}</span>
            </div>
        </div>

        <nav aria-label="{{ __('app.nav.menu') }}" class="flex flex-col gap-0.5">
            @foreach ($items as $item)
                <x-nav.item :item="$item" />
            @endforeach
        </nav>

        @unless (auth()->user()->isPlatformAdmin())
            <a href="{{ route('account.alerts.edit') }}" class="nav-item mt-auto w-full">
                <x-icon name="quotes" />
                {{ __('app.nav.my_alerts') }}
            </a>
        @endunless
        <a href="{{ route('password.change') }}" class="nav-item w-full @if (auth()->user()->isPlatformAdmin()) mt-auto @endif">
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

        <form method="POST" action="{{ route('logout') }}" class="border-t border-line pt-3">
            @csrf
            <button type="submit" class="nav-item w-full">
                <x-icon name="logout" />
                {{ __('app.nav.logout') }}
            </button>
        </form>
    </div>
</div>
