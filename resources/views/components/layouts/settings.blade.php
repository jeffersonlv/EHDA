@props(['title' => null, 'routes' => null])
{{-- Usuários, perfis e ajustes servem a duas áreas (ADR-0016): Configurações da empresa e /admin/companies/{company}. --}}
@if ($routes?->platform())
    <x-layouts.admin :title="$title">
        {{ $slot }}
    </x-layouts.admin>
@else
    <x-layouts.app :title="$title">
        {{ $slot }}
    </x-layouts.app>
@endif
