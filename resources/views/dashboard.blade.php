<x-layouts.app :title="__('app.dashboard.title')">
    <x-page-header :title="__('app.dashboard.title')" :subtitle="$today" />

    <section class="card flex flex-col items-center gap-3 px-4 py-12 text-center sm:px-6">
        <span class="grid h-12 w-12 place-items-center rounded-full bg-brand-50 text-brand-700" aria-hidden="true">
            <x-icon name="inbox" :size="22" />
        </span>
        <h2 class="section-title">{{ __('app.dashboard.empty_title') }}</h2>
        <p class="max-w-prose text-sm text-ink-muted">{{ __('app.dashboard.empty_text') }}</p>
    </section>
</x-layouts.app>
