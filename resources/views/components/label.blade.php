@props(['for', 'required' => false])
<label for="{{ $for }}" {{ $attributes->merge(['class' => 'field-label']) }}>{{ $slot }}@if ($required) <span class="field-required" aria-hidden="true">*</span>@endif</label>
