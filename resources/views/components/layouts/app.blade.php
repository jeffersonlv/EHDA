@props(['title' => null])
{{-- Área da empresa. --}}
@php
    $user = auth()->user()->loadMissing(['company', 'role']);
    $items = app(\App\Support\Navigation::class)->items($user);
    $lockedItems = app(\App\Support\Navigation::class)->locked($user);
@endphp
<x-layouts.shell :title="$title" :items="$items" :locked-items="$lockedItems" :context-label="__('app.layout.company')" :context-name="$user->company->name">
    {{ $slot }}
</x-layouts.shell>
