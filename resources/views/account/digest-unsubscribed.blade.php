<x-layouts.guest :title="__('digest.unsubscribed.title')">
    <div class="flex flex-col gap-4">
        <h1 class="page-title">{{ __('digest.unsubscribed.title') }}</h1>
        <p class="page-subtitle">{{ __('digest.unsubscribed.text') }}</p>
        <a href="{{ route('login') }}" class="btn btn-primary max-sm:w-full">{{ __('digest.unsubscribed.login') }}</a>
    </div>
</x-layouts.guest>
