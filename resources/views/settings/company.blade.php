<x-layouts.app :title="__('settings.company.title')">
    <x-page-header help="settings_company" :title="__('settings.title')" :subtitle="__('settings.subtitle')" />

    <x-settings.tabs active="company" />

    {{-- A04a, RA20: plano e capacidade só para o Admin (esta tela é só dele). Só reflete o servidor. --}}
    <section class="card" aria-labelledby="plan-title">
        <div class="card-body form-grid">
            <div class="span-full">
                <h2 id="plan-title" class="text-base font-semibold">{{ __('plans.screen.title') }}</h2>
                <p class="mt-1 text-sm text-ink-muted">{{ __('plans.screen.plan_is', ['plan' => $features->label()]) }}</p>
            </div>
            <div class="min-w-0">
                <p class="field-label">{{ __('plans.screen.users') }}</p>
                <p class="mt-1.5 text-sm tabular-nums">{{ __('plans.screen.users_value', ['used' => $usedUsers, 'max' => $features->maxUsers()]) }}</p>
            </div>
            <div class="min-w-0">
                <p class="field-label">{{ __('plans.screen.storage') }}</p>
                <p class="mt-1.5 text-sm tabular-nums">
                    @if ($features->canUpload())
                        {{ number_format($usedBytes / 1048576, 0, ',', '.') }} de {{ number_format($features->storageBytes() / 1048576, 0, ',', '.') }} MB
                    @else
                        {{ __('plans.screen.no_upload') }}
                    @endif
                </p>
            </div>
            <div class="span-full">
                <p class="text-sm">{{ __('plans.screen.digest.'.$features->digest()) }}</p>
                @unless ($features->mcp())
                    <p class="mt-2 text-sm text-ink-muted">{{ __('plans.screen.ia_locked') }}</p>
                @endunless
            </div>
            @if ($canCancelPlan)
                <div class="span-full">
                    <h3 class="text-sm font-semibold">{{ __('plans.cancel.title') }}</h3>
                    <p class="mt-1 text-sm text-ink-muted">{{ __('plans.cancel.help') }}</p>
                    @if ($cancelScheduled)
                        <p class="mt-2 text-sm">{{ __('plans.cancel.scheduled') }}</p>
                    @endif
                    <div class="mt-3 flex flex-wrap gap-2">
                        <x-confirm-form :action="route('settings.company.plan.cancel')" method="POST" :confirm="__('plans.cancel.confirm_now')">
                            <input type="hidden" name="mode" value="now">
                            <button type="submit" class="btn btn-secondary text-danger-fg">{{ __('plans.cancel.now') }}</button>
                        </x-confirm-form>
                        @unless ($cancelScheduled)
                            <x-confirm-form :action="route('settings.company.plan.cancel')" method="POST" :confirm="__('plans.cancel.confirm_period')">
                                <input type="hidden" name="mode" value="period_end">
                                <button type="submit" class="btn btn-secondary">{{ __('plans.cancel.period') }}</button>
                            </x-confirm-form>
                        @endunless
                        @if ($cancelScheduled)
                            <x-confirm-form :action="route('settings.company.plan.cancel.undo')" method="POST" :confirm="__('plans.cancel.confirm_undo')">
                                <button type="submit" class="btn btn-primary">{{ __('plans.cancel.undo') }}</button>
                            </x-confirm-form>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </section>

    <form method="POST" action="{{ route('settings.company.update') }}" class="flex flex-col gap-5" novalidate>
        @csrf
        @method('PUT')

        <section class="card">
            <div class="card-body form-grid">
                <div class="min-w-0">
                    <p class="field-label">{{ __('settings.company.legal_name') }}</p>
                    <p class="mt-1.5 text-sm">{{ $company->legal_name }}</p>
                </div>
                <div class="min-w-0">
                    <p class="field-label">{{ __('settings.company.cnpj') }}</p>
                    <p class="mt-1.5 text-sm tabular-nums">{{ $company->formattedCnpj() }}</p>
                </div>
                <p class="span-full text-xs text-ink-muted">{{ __('settings.company.identity_hint') }}</p>

                <x-form.input name="document_alert_days" type="number" inputmode="numeric" min="1" max="365" :label="__('settings.company.document_alert_days')" :value="old('document_alert_days', $company->documentAlertDays())" required :hint="__('settings.company.document_alert_days_hint')" />
                <x-form.input name="default_tax_pct" inputmode="decimal" :label="__('settings.company.default_tax_pct')" :value="old('default_tax_pct', $company->defaultTaxPct())" :hint="__('settings.company.default_tax_pct_hint')" />
                <x-form.select name="timezone" :label="__('settings.company.timezone')" required :options="collect($zones)->mapWithKeys(fn ($zone) => [$zone => $zone])->all()" :value="old('timezone', $company->timezone())" />
                <div class="span-full">
                    <label class="inline-flex min-h-touch items-center gap-2 text-sm lg:min-h-[2.5rem]">
                        <input type="checkbox" name="input_formatting" value="1" class="checkbox" @checked(old('input_formatting', $company->inputFormattingEnabled()))>
                        <span>{{ __('settings.company.input_formatting') }}</span>
                    </label>
                    <p class="mt-1 text-xs text-ink-muted">{{ __('settings.company.input_formatting_hint') }}</p>
                </div>
                <div class="min-w-0">
                    <x-form.input name="phone" type="tel" :label="__('phones.phone')" :value="old('phone', $company->phone)" maxlength="20" autocomplete="off" />
                    <label class="mt-2 inline-flex min-h-touch items-center gap-2 text-sm lg:min-h-[2.5rem]">
                        <input type="checkbox" name="phone_is_whatsapp" value="1" class="checkbox" @checked(old('phone_is_whatsapp', $company->phone_is_whatsapp))>
                        <span>{{ __('phones.is_whatsapp') }}</span>
                    </label>
                    @php $whatsappHref = \App\Support\WhatsAppLink::url($company->phone, (bool) $company->phone_is_whatsapp); @endphp
                    @if ($whatsappHref)
                        <p class="mt-1 text-sm"><a href="{{ $whatsappHref }}" target="_blank" rel="noopener noreferrer" class="link">{{ __('phones.open_whatsapp') }}</a></p>
                    @endif
                </div>
            </div>
        </section>

        <x-form-actions>
            <button type="submit" class="btn btn-primary">{{ __('settings.company.save') }}</button>
        </x-form-actions>
    </form>
</x-layouts.app>
