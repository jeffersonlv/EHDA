@props(['title' => null])
{{-- Área da plataforma (/admin): mesma casca, menu só "Empresas". --}}
@php
    $items = app(\App\Support\Navigation::class)->items(auth()->user(), 'admin');
@endphp
<x-layouts.shell :title="$title" :items="$items" :context-name="__('admin.area')">
    {{ $slot }}
</x-layouts.shell>
