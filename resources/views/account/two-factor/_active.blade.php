<form method="POST" action="{{ route('account.two-factor.recovery-codes') }}" class="flex flex-col gap-[1.125rem]" novalidate>
    @csrf
    <div class="text-sm">
        <p class="font-semibold text-success-fg">{{ __('two_factor.is_active') }}</p>
        <p class="mt-1 text-ink-muted">{{ trans_choice('two_factor.codes_left', count($active->recovery_codes ?? [])) }}</p>
    </div>
    @include('account.two-factor._password')
    <div class="flex flex-wrap gap-3">
        <button type="submit" class="btn btn-secondary max-sm:w-full">{{ __('two_factor.renew_codes') }}</button>
        <button type="submit" name="_method" value="DELETE" formaction="{{ route('account.two-factor.destroy') }}" class="btn btn-secondary text-danger-fg max-sm:w-full">{{ __('two_factor.disable') }}</button>
    </div>
</form>
