@props(['active'])
{{-- Abas das Configurações: pílulas abaixo de 1024 px, sublinhado no desktop (mesmo componente .tabs do edital). --}}
<nav class="tabs" aria-label="{{ __('settings.tabs.label') }}">
    @foreach (['users' => 'settings.users.index', 'roles' => 'settings.roles.index', 'company' => 'settings.company.edit'] as $key => $route)
        <a href="{{ route($route) }}" class="tab" @if ($key === $active) aria-current="page" @endif>{{ __("settings.tabs.{$key}") }}</a>
    @endforeach
</nav>
