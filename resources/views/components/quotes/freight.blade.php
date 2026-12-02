@props(['quote'])
{{-- Frete: 0 = "Incluso (CIF)"; nulo numa devolutiva = "Não informado"; sem resposta = "—". --}}
@if (! $quote->isAnswered())
    <span>{{ __('app.common.none') }}</span>
@elseif ($quote->freight === null)
    <span class="text-ink-muted">{{ __('quotes.freight.unknown') }}</span>
@elseif (\App\Support\Money::toCents((string) $quote->freight) === 0)
    <span>{{ __('quotes.freight.included') }}</span>
@else
    <x-quotes.money :value="$quote->freight" />
@endif
