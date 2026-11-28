@props(['title', 'subtitle' => null])
<div class="flex flex-wrap items-end justify-between gap-4">
    <div class="flex min-w-0 flex-col">
        <h1 class="page-title">{{ $title }}</h1>
        @if ($subtitle)
            <p class="page-subtitle">{{ $subtitle }}</p>
        @endif
    </div>
    @isset($actions)
        <div class="flex w-full flex-wrap gap-2 sm:w-auto [&>*]:flex-auto sm:[&>*]:flex-none">{{ $actions }}</div>
    @endisset
</div>
