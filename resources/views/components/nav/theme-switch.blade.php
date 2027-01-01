{{-- Escolha de tema (claro, escuro ou do sistema). Fica no menu da conta e na gaveta do celular. --}}
<div x-data="themeMode" role="group" aria-label="{{ __('app.theme.label') }}" class="flex flex-col gap-1 px-3 py-2">
    <span class="text-xs font-semibold text-ink-muted">{{ __('app.theme.label') }}</span>
    <div class="seg grid w-full grid-cols-3">
        <button type="button" class="justify-center px-1 text-[0.8125rem]" x-on:click="chooseSystem" x-bind:aria-pressed="systemPressed" aria-pressed="false">{{ __('app.theme.system') }}</button>
        <button type="button" class="justify-center px-1 text-[0.8125rem]" x-on:click="chooseLight" x-bind:aria-pressed="lightPressed" aria-pressed="false">{{ __('app.theme.light') }}</button>
        <button type="button" class="justify-center px-1 text-[0.8125rem]" x-on:click="chooseDark" x-bind:aria-pressed="darkPressed" aria-pressed="false">{{ __('app.theme.dark') }}</button>
    </div>
</div>
