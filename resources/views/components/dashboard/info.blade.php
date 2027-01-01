{{-- Ícone "i" com a origem do dado (ADR-0022). Abre com clique ou toque; fecha com Esc ou clique fora. --}}
@props(['text', 'label'])
<span class="relative inline-flex shrink-0 align-middle" x-data="infoTip" x-on:keydown.escape.window="close()">
    <button type="button"
        class="grid h-8 w-8 place-items-center rounded-full border border-line text-sm font-semibold text-ink-muted hover:border-brand-600 hover:text-brand-link focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand-600"
        x-on:click="toggle()" :aria-expanded="open ? 'true' : 'false'" aria-haspopup="true"
        aria-label="{{ $label }}">i</button>
    <span x-show="open" x-cloak x-on:click.outside="close()" role="tooltip"
        class="absolute right-0 top-full z-20 mt-2 w-64 max-w-[80vw] rounded-lg border border-line bg-surface p-3 text-left text-xs font-normal leading-relaxed text-ink shadow-menu">{{ $text }}</span>
</span>
