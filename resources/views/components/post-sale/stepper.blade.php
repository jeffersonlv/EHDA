@props(['steps', 'showMargin' => true])
{{-- Empenho → Compra → (Nota fiscal — em breve) → Margem. Só existência: seguro para quem não vê Margens (o passo Margem some). --}}
@php
    $items = [['key' => 'commitment', 'label' => __('post_sale.stepper.commitment')], ['key' => 'purchase', 'label' => __('post_sale.stepper.purchase')]];
    $items[] = ['key' => 'invoice', 'label' => __('post_sale.stepper.invoice_soon')];
    if ($showMargin) {
        $items[] = ['key' => 'margin', 'label' => __('post_sale.stepper.margin')];
    }
@endphp
<nav aria-label="{{ __('post_sale.stepper.label') }}" class="card">
    <ol class="flex flex-col gap-3 p-4 sm:flex-row sm:items-stretch sm:gap-4">
        @foreach ($items as $i => $item)
            @php $disabled = $item['key'] === 'invoice'; $state = $disabled ? null : $steps[$item['key']]; @endphp
            <li class="flex min-w-0 flex-1 items-center gap-3 rounded-lg border border-line-soft px-3 py-2 {{ $disabled ? 'text-ink-muted' : '' }}" @if ($disabled) aria-disabled="true" @endif>
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-neutral-bg text-sm font-semibold tabular-nums" aria-hidden="true">{{ $i + 1 }}</span>
                <span class="flex min-w-0 flex-col gap-1">
                    <span class="text-sm font-semibold">{{ $item['label'] }}</span>
                    <span class="badge {{ $state ? $state->badgeClass() : 'badge-neutral' }} w-fit">{{ $state ? $state->label() : __('post_sale.stepper.state.soon') }}</span>
                </span>
            </li>
        @endforeach
    </ol>
</nav>
