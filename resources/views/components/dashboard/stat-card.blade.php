{{-- Cartão do painel (M6a). $card vem de DashboardData; só números e datas, valor em R$ apenas no cartão de empenhos. --}}
@props(['card'])
@php
    $tone = match ($card['tone'] ?? 'neutral') {
        'danger' => 'text-danger-fg',
        'warning' => 'text-warning-fg',
        default => 'text-ink',
    };
    $id = 'card-'.$card['key'];
@endphp
<section class="card flex min-w-0 flex-col" aria-labelledby="{{ $id }}" data-card="{{ $card['key'] }}">
    <div class="flex flex-1 flex-col gap-1 p-4 sm:p-5">
        <h2 id="{{ $id }}" class="text-sm font-semibold text-ink-soft">{{ $card['label'] }}</h2>
        <p class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
            <span class="font-display text-4xl font-bold leading-none tabular-nums {{ $tone }}" data-value>{{ $card['value'] }}</span>
            @isset($card['caption'])
                <span class="text-sm text-ink-muted">{{ $card['caption'] }}</span>
            @endisset
            @if (! empty($card['money']))
                <span class="text-base font-semibold tabular-nums text-ink" data-money>{{ $card['money'] }}</span>
            @endif
        </p>
        @if (! empty($card['hint']))
            <p class="text-sm text-ink-muted">{{ $card['hint'] }}</p>
        @endif
        @if (! empty($card['items']))
            <ul class="mt-2 flex flex-col gap-1 border-t border-line-soft pt-2 text-sm">
                @foreach ($card['items'] as $item)
                    <li class="flex items-center justify-between gap-3">
                        <a href="{{ $item['href'] }}" class="link link-touch min-w-0 truncate">{{ $item['label'] }}</a>
                        <span class="shrink-0 tabular-nums text-ink-muted">{{ $item['detail'] }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
    @if (! empty($card['href']))
        <div class="border-t border-line-soft px-4 py-2 sm:px-5">
            <a href="{{ $card['href'] }}" class="link link-touch">{{ __('dashboard.see') }}<span class="sr-only"> {{ $card['label'] }}</span></a>
        </div>
    @endif
</section>
