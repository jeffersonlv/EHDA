@props(['editUrl' => null, 'editLabel' => null, 'deleteUrl' => null, 'confirm' => null, 'name' => ''])
{{-- Ações da linha: Editar/Ver (link) e Excluir (formulário com confirmação). Sem permissão, o botão não aparece. --}}
<div class="flex flex-wrap items-center justify-end gap-2 max-sm:justify-start">
    {{ $slot }}
    @if ($editUrl)
        <a href="{{ $editUrl }}" class="btn btn-secondary">{{ $editLabel ?? __('app.actions.edit') }}<span class="sr-only"> {{ $name }}</span></a>
    @endif
    @if ($deleteUrl)
        <x-confirm-form :action="$deleteUrl" method="DELETE" :confirm="$confirm">
            <button type="submit" class="btn btn-secondary text-danger-fg">{{ __('app.actions.delete') }}<span class="sr-only"> {{ $name }}</span></button>
        </x-confirm-form>
    @endif
</div>
