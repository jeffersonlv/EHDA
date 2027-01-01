@props(['name', 'id' => null, 'autocomplete' => 'current-password', 'describedby' => null])
@php
    $id ??= $name;
    $hasError = $errors->has($name);
@endphp
<div x-data="passwordToggle" class="relative mt-1.5"
     data-show="{{ __('app.auth.show_password') }}" data-hide="{{ __('app.auth.hide_password') }}">
    <input id="{{ $id }}" name="{{ $name }}" type="password" x-bind:type="inputType" required autocomplete="{{ $autocomplete }}"
           @if ($hasError) aria-invalid="true" aria-describedby="{{ $name }}-error" @elseif ($describedby) aria-describedby="{{ $describedby }}" @endif
           class="input mt-0 pr-24">
    <button type="button" x-on:click="toggle" x-text="label" x-bind:aria-pressed="pressed" aria-pressed="false" aria-controls="{{ $id }}"
            class="absolute inset-y-0 right-0 flex min-w-touch items-center rounded-r-md px-3 text-sm font-semibold text-brand-link hover:text-brand-link-hover">{{ __('app.auth.show_password') }}</button>
</div>
