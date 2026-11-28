@props(['name', 'label', 'value' => null, 'required' => false, 'hint' => null, 'disabled' => false, 'rows' => 4])
@php $id = $name; @endphp
<div {{ $attributes->only('class')->merge(['class' => 'min-w-0']) }}>
    <x-label :for="$id" :required="$required">{{ $label }}</x-label>
    <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $rows }}" class="input"
              @if ($required) required @endif @if ($disabled) disabled @endif
              @if ($hint) aria-describedby="{{ $id }}-hint" @endif
              @error($name) aria-invalid="true" @enderror
              {{ $attributes->except('class') }}>{{ $value }}</textarea>
    @if ($hint)
        <p id="{{ $id }}-hint" class="field-hint">{{ $hint }}</p>
    @endif
    <x-input-error :name="$name" />
</div>
