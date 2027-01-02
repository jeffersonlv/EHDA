@php
    // Largura do widget: mesma grade nos três tamanhos (celular 1 coluna, tablet 2, desktop 12).
    // As classes ficam escritas aqui inteiras para o Tailwind encontrá-las na varredura.
    $span = match ($widget['width']) {
        4 => 'md:col-span-1 lg:col-span-4',
        6 => 'md:col-span-1 lg:col-span-6',
        default => 'md:col-span-2 lg:col-span-12',
    };
    $widths = [4 => 'width_third', 6 => 'width_half', 12 => 'width_full'];
    $data = $widget['data'];
@endphp

<section class="card flex min-w-0 flex-col gap-3 p-4 sm:p-5 {{ $span }}" data-board-widget data-widget="{{ $widget['key'] }}" draggable="true" @dragstart="startDrag" @dragover.prevent="overDrag" @drop.prevent="dropOn" aria-labelledby="widget-{{ $widget['key'] }}">
    <header class="flex items-start justify-between gap-2">
        <div class="flex min-w-0 items-center gap-2">
            <span class="hidden cursor-grab text-ink-muted sm:inline" title="{{ __('widgets.card.drag') }}" aria-hidden="true">⠿</span>
            <h2 id="widget-{{ $widget['key'] }}" class="section-title truncate">{{ $widget['title'] }}</h2>
        </div>

        <details class="relative shrink-0">
            <summary class="btn btn-secondary min-h-touch cursor-pointer list-none px-3" aria-label="{{ __('widgets.card.menu') }}">⋯</summary>
            <div class="absolute right-0 z-10 mt-2 flex w-56 flex-col gap-1 rounded-lg border border-line bg-surface p-2 shadow-lg">
                <p class="px-2 pt-1 text-xs font-medium uppercase tracking-wide text-ink-muted">{{ __('widgets.card.width') }}</p>
                <div class="flex gap-1 px-1">
                    @foreach ($widths as $value => $label)
                        <form method="POST" action="{{ route('widgets.update', $widget['key']) }}" class="flex-1">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="width" value="{{ $value }}">
                            <button type="submit" class="btn btn-secondary min-h-touch w-full px-1 text-sm @if ($widget['width'] === $value) btn-primary @endif" @if ($widget['width'] === $value) aria-pressed="true" @endif>{{ __('widgets.card.'.$label) }}</button>
                        </form>
                    @endforeach
                </div>

                @if ($widget['up'] !== null)
                    <form method="POST" action="{{ route('widgets.reorder') }}">
                        @csrf
                        @foreach ($widget['up'] as $key)
                            <input type="hidden" name="keys[]" value="{{ $key }}">
                        @endforeach
                        <button type="submit" class="link link-touch w-full px-2 py-2 text-left text-sm">{{ __('widgets.card.move_up') }}</button>
                    </form>
                @endif
                @if ($widget['down'] !== null)
                    <form method="POST" action="{{ route('widgets.reorder') }}">
                        @csrf
                        @foreach ($widget['down'] as $key)
                            <input type="hidden" name="keys[]" value="{{ $key }}">
                        @endforeach
                        <button type="submit" class="link link-touch w-full px-2 py-2 text-left text-sm">{{ __('widgets.card.move_down') }}</button>
                    </form>
                @endif

                @if ($widget['exportable'])
                    <a href="{{ route('widgets.export', array_merge(['widget' => $widget['key']], $periodQuery)) }}" class="link link-touch px-2 py-2 text-sm">{{ __('widgets.card.export') }}</a>
                @endif

                <form method="POST" action="{{ route('widgets.update', $widget['key']) }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="hidden" value="1">
                    <button type="submit" class="link link-touch w-full px-2 py-2 text-left text-sm">{{ __('widgets.card.hide') }}</button>
                </form>
                <form method="POST" action="{{ route('widgets.destroy', $widget['key']) }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="link link-touch w-full px-2 py-2 text-left text-sm text-danger">{{ __('widgets.card.remove') }}</button>
                </form>
            </div>
        </details>
    </header>

    @if ($widget['failed'])
        <p class="rounded-lg bg-surface-alt px-3 py-4 text-sm text-ink-muted" role="status">{{ __('widgets.card.failed') }}</p>
    @elseif ($data !== null && $data['kind'] === 'kpis')
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-3">
            @foreach ($data['items'] as $item)
                <div class="flex min-w-0 flex-col gap-1 rounded-lg bg-surface-alt p-3">
                    <span class="text-xs font-medium text-ink-muted">{{ $item['label'] }}</span>
                    <span class="min-w-0 break-words text-xl font-semibold tabular-nums sm:text-2xl">
                        @if ($item['url'])
                            <a href="{{ $item['url'] }}" class="link">{{ $item['value'] }}</a>
                        @else
                            {{ $item['value'] }}
                        @endif
                    </span>
                    @if ($item['hint'])
                        <span class="text-xs text-ink-muted">{{ $item['hint'] }}</span>
                    @endif
                </div>
            @endforeach
        </div>
        @if (! $widget['periodable'])
            <p class="text-xs text-ink-muted">{{ __('widgets.card.not_applicable') }}</p>
        @endif
    @elseif ($data !== null && $data['kind'] === 'alerts')
        <x-dashboard.alert-list :alerts="$data['items']" />
    @elseif ($data !== null)
        @if ($data['items'] === [])
            <p class="rounded-lg bg-surface-alt px-3 py-4 text-sm text-ink-muted">{{ $data['empty'] ?? __('widgets.card.empty') }}</p>
        @else
            <ul class="flex flex-col divide-y divide-line">
                @foreach ($data['items'] as $item)
                    <li class="flex min-w-0 items-center justify-between gap-3 py-2">
                        <div class="min-w-0">
                            @if ($item['url'])
                                <a href="{{ $item['url'] }}" class="link block truncate text-sm font-medium">{{ $item['title'] }}</a>
                            @else
                                <span class="block truncate text-sm font-medium">{{ $item['title'] }}</span>
                            @endif
                            @if ($item['meta'])
                                <span class="block truncate text-xs text-ink-muted">{{ $item['meta'] }}</span>
                            @endif
                        </div>
                        @if ($item['value'] !== null)
                            <span class="shrink-0 text-sm font-semibold tabular-nums">{{ $item['value'] }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
        @if ($data['note'])
            <p class="text-xs text-ink-muted">{{ $data['note'] }}</p>
        @endif
        @if (! $widget['periodable'])
            <p class="text-xs text-ink-muted">{{ __('widgets.card.not_applicable') }}</p>
        @endif
    @endif
</section>
