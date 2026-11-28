@props(['name', 'label', 'value' => null, 'type' => 'text', 'required' => false, 'hint' => null, 'disabled' => false, 'id' => null])
@php
    $id ??= str_replace(['[', ']', '.'], ['-', '', '-'], $name);
    $dotted = trim(str_replace(['[', ']'], ['.', ''], $name), '.');
    $describedBy = trim(($hint ? $id.'-hint ' : '').($errors->has($dotted) ? $id.'-error' : ''));
@endphp
<div {{ $attributes->only('class')->merge(['class' => 'min-w-0']) }}>
    <x-label :for="$id" :required="$required">{{ $label }}</x-label>
    <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" value="{{ $value }}" class="input"
           @if ($required) required @endif @if ($disabled) disabled @endif
           @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
           @error($dotted) aria-invalid="true" @enderror
           {{ $attributes->except('class') }}>
    @if ($hint)
        <p id="{{ $id }}-hint" class="field-hint">{{ $hint }}</p>
    @endif
    @error($dotted)
        <p id="{{ $id }}-error" class="field-error">{{ $message }}</p>
    @enderror
</div>
