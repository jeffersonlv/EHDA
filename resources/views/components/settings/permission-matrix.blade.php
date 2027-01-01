@props(['matrix' => [], 'readOnly' => false])
{{-- Matriz módulos × 5 ações (ADR-0012). Celular: um card por módulo (.rtable); "Ver" é ligado também no servidor. --}}
@php
    use App\Enums\Module;
    use App\Enums\PermissionAction;
    $actions = PermissionAction::cases();
    $selected = old('matrix', $matrix);
@endphp
<div x-data="permissionMatrix">
    @unless ($readOnly)
        <div class="flex flex-wrap gap-2 border-b border-line px-4 py-3 sm:px-5">
            <button type="button" x-on:click="checkAll" class="btn btn-secondary">{{ __('settings.roles.matrix.check_all') }}</button>
            <button type="button" x-on:click="clearAll" class="btn btn-secondary">{{ __('settings.roles.matrix.clear') }}</button>
        </div>
    @endunless
    <table class="rtable" x-on:change="changed">
        <thead>
            <tr>
                <th scope="col">{{ __('settings.roles.matrix.module') }}</th>
                @foreach ($actions as $action)
                    <th scope="col" class="text-center">{{ __('permissions.actions.'.$action->value) }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach (Module::cases() as $module)
                <tr>
                    <th scope="row" data-label="{{ __('settings.roles.matrix.module') }}" class="px-4 py-3 text-left text-sm font-semibold normal-case tracking-normal text-ink max-sm:border-0 max-sm:bg-transparent max-sm:px-0">{{ $module->label() }}</th>
                    @foreach ($actions as $action)
                        <td data-label="{{ __('permissions.actions.'.$action->value) }}" class="sm:text-center">
                            @if ($module->supports($action))
                                <label class="inline-flex min-h-touch min-w-touch cursor-pointer items-center justify-center">
                                    <input type="checkbox" name="matrix[{{ $module->value }}][]" value="{{ $action->value }}"
                                           data-action="{{ $action->value }}" class="h-5 w-5 rounded border-line text-brand-link focus:ring-brand-600"
                                           @checked(in_array($action->value, $selected[$module->value] ?? [], true)) @disabled($readOnly)>
                                    <span class="sr-only">{{ $module->label() }} · {{ __('permissions.actions.'.$action->value) }}</span>
                                </label>
                            @else
                                <span class="text-xs text-ink-muted">{{ __('settings.roles.matrix.not_applicable') }}</span>
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
    @error('matrix')
        <p class="field-error px-4 pb-3 sm:px-5">{{ $message }}</p>
    @enderror
</div>
