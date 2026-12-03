@php
    $support = \App\Services\Support\Impersonation::state();
@endphp
@if ($support !== null)
    {{-- Acesso de suporte (ADR-0016): faixa fixa em toda página enquanto durar o acesso. --}}
    <div role="region" aria-label="{{ __('support.banner.label') }}" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 bg-warning-bg px-4 py-2 text-sm text-warning-fg sm:px-6 lg:px-8">
        <p class="min-w-0 break-words">
            <strong class="font-semibold">{{ __('support.banner.title') }}</strong>
            {{ __('support.banner.as', ['name' => auth()->user()->name, 'company' => auth()->user()->company?->name]) }}
            <span class="text-xs">{{ __('support.banner.expires', ['time' => \Illuminate\Support\Carbon::createFromTimestamp(\App\Services\Support\Impersonation::expiresAt($support), auth()->user()->company?->timezone())->format('H:i')]) }}</span>
        </p>
        <form method="POST" action="{{ route('support.impersonation.end') }}">
            @csrf
            <button type="submit" class="btn btn-secondary">{{ __('support.banner.leave') }}</button>
        </form>
    </div>
@endif
