@props(['title', 'text' => null, 'icon' => 'inbox'])
<div class="flex flex-col items-center gap-2 px-4 py-12 text-center sm:px-6">
    <span class="grid h-12 w-12 place-items-center rounded-full bg-brand-50 text-brand-link" aria-hidden="true">
        <x-icon :name="$icon" :size="22" />
    </span>
    <p class="font-semibold">{{ $title }}</p>
    @if ($text)
        <p class="max-w-prose text-sm text-ink-muted">{{ $text }}</p>
    @endif
    {{ $slot }}
</div>
