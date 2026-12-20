@props(['title', 'subtitle' => null, 'help' => null, 'helpReplace' => []])
<div class="flex flex-wrap items-end justify-between gap-4">
    <div class="flex min-w-0 flex-col">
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
