@props(['name', 'label', 'options' => [], 'value' => null, 'required' => false, 'placeholder' => null, 'disabled' => false, 'hint' => null])
{{-- options: [valor => rótulo]. --}}
@php $id = $name; @endphp
<div {{ $attributes->only('class')->merge(['class' => 'min-w-0']) }}>
    <x-label :for="$id" :required="$required">{{ $label }}</x-label>
    <select x-picker id="{{ $id }}" name="{{ $name }}" class="input"
            @if ($required) required @endif @if ($disabled) disabled @endif
            @if ($hint) aria-describedby="{{ $id }}-hint" @endif
            @error($name) aria-invalid="true" @enderror
            {{ $attributes->except('class') }}>
        @if ($placeholder !== null)
            <option value="">{{ $placeholder }}</option>
        @endif
        @foreach ($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}" @selected((string) $value === (string) $optionValue)>{{ $optionLabel }}</option>
        @endforeach
    </select>
    @if ($hint)
        <p id="{{ $id }}-hint" class="field-hint">{{ $hint }}</p>
    @endif
    <x-input-error :name="$name" />
</div>
