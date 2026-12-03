<x-layouts.guest :title="__('digest.confirm.title')">
    <form method="POST" action="{{ $action }}" class="flex flex-col gap-4">
        @csrf
        <h1 class="page-title">{{ __('digest.confirm.title') }}</h1>
        <p class="page-subtitle">{{ __('digest.confirm.text') }}</p>
        <button type="submit" class="btn btn-primary max-sm:w-full">{{ __('digest.confirm.button') }}</button>
        <a href="{{ route('login') }}" class="link link-touch">{{ __('digest.confirm.cancel') }}</a>
    </form>
</x-layouts.guest>
