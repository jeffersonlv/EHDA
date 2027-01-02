<x-dynamic-component :component="auth()->user()->isPlatformAdmin() ? 'layouts.admin' : 'layouts.app'" :title="__('two_factor.title')">
    <div class="flex max-w-[480px] flex-col gap-5">
        <div>
            <h1 class="page-title">{{ __('two_factor.title') }}</h1>
            <p class="page-subtitle">{{ __('two_factor.intro') }}</p>
        </div>

        @if ($newCodes !== [])
            @include('account.two-factor._codes')
        @endif

        @if ($active)
            @include('account.two-factor._active')
        @elseif ($pending)
            @include('account.two-factor._pending')
        @else
            <form method="POST" action="{{ route('account.two-factor.store') }}" class="flex flex-col gap-[1.125rem]" novalidate>
                @csrf
                <p class="text-sm text-ink-muted">{{ __('two_factor.optional') }}</p>
                @include('account.two-factor._password')
                <x-button class="btn-block">{{ __('two_factor.enable') }}</x-button>
            </form>
        @endif
    </div>
</x-dynamic-component>
