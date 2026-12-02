@props(['value' => null])
{{-- Valor em reais a partir do decimal do banco; vazio vira "—". --}}
<span {{ $attributes->merge(['class' => 'whitespace-nowrap tabular-nums']) }}>{{ $value === null ? __('app.common.none') : \App\Support\Money::format(\App\Support\Money::toCents((string) $value)) }}</span>
