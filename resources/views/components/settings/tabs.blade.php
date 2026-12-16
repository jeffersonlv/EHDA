@props(['active', 'routes' => null])
{{-- Abas: pílulas abaixo de 1024 px, sublinhado no desktop (mesmo componente .tabs do edital).
     Na plataforma (ADR-0016): Dados, Usuários e Perfis da empresa da URL. Durante o acesso de suporte as abas bloqueadas somem. --}}
@php
    $routes ??= new \App\Support\SettingsRoutes;
    $tabs = $routes->platform()
        ? ['company' => route('admin.companies.edit', $routes->company()), 'plan' => route('admin.companies.plan.edit', $routes->company()), 'users' => $routes->url('users.index'), 'roles' => $routes->url('roles.index')]
        : (app(\App\Services\Support\Impersonation::class)::state() !== null
            ? ['company' => route('settings.company.edit')]
            : ['users' => route('settings.users.index'), 'roles' => route('settings.roles.index'), 'company' => route('settings.company.edit'), 'storage' => route('settings.storage.edit'), 'mcp' => route('settings.mcp.index'), 'logs' => route('settings.logs.index')]);
@endphp
@if ($routes->platform())
    <p class="text-sm text-ink-muted">{{ __('admin.companies.in_company') }} <strong class="font-semibold text-ink">{{ $routes->company()->name }}</strong></p>
@endif
<nav class="tabs" aria-label="{{ __('settings.tabs.label') }}">
    @foreach ($tabs as $key => $url)
        <a href="{{ $url }}" class="tab" @if ($key === $active) aria-current="page" @endif>{{ $routes->platform() && $key === 'company' ? __('admin.companies.tab_data') : __("settings.tabs.{$key}") }}</a>
    @endforeach
</nav>
