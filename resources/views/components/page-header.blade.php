@props(['title', 'subtitle' => null, 'help' => null, 'helpReplace' => [], 'breadcrumbs' => []])
<div class="flex flex-wrap items-end justify-between gap-4">
    <div class="flex min-w-0 flex-col">
        @if ($breadcrumbs !== [])
            {{-- Trilha de navegação: a última etapa é a página atual, sem link. --}}
            <nav aria-label="{{ __('app.ux.breadcrumbs') }}" class="mb-1 min-w-0 text-xs text-ink-muted">
                <ol class="flex flex-wrap items-center gap-1">
                    @foreach ($breadcrumbs as $crumb)
                        <li class="flex min-w-0 items-center gap-1">
                            @if (! $loop->last && ! empty($crumb['url']))
                                <a href="{{ $crumb['url'] }}" class="link link-touch min-w-0 break-words">{{ $crumb['label'] }}</a>
                                <span aria-hidden="true">/</span>
                            @else
                                <span aria-current="page" class="min-w-0 break-words text-ink">{{ $crumb['label'] }}</span>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </nav>
        @endif
        <div class="flex min-w-0 items-center gap-2">
            <h1 class="page-title">{{ $title }}</h1>
            @if ($help)
                <x-page-help :page="$help" :replace="$helpReplace" />
            @endif
        </div>
        @if ($subtitle)
            <p class="page-subtitle">{{ $subtitle }}</p>
        @endif
    </div>
    @isset($actions)
        <div class="flex w-full flex-wrap gap-2 sm:w-auto [&>*]:flex-auto sm:[&>*]:flex-none">{{ $actions }}</div>
    @endisset
</div>
