@props(['rows'])
{{-- Ajustes individuais: Herdar/Permitir/Negar por célula; o texto do efeito vem do servidor (PermissionResolver). --}}
@php
    $posted = old('overrides', []);
@endphp
<table class="rtable">
    <thead>
        <tr>
            <th scope="col">{{ __('settings.permissions.module') }}</th>
            @foreach (\App\Enums\PermissionAction::cases() as $action)
                <th scope="col">{{ __('permissions.actions.'.$action->value) }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @foreach ($rows as $row)
            @php $cells = collect($row['cells'])->keyBy(fn ($cell) => $cell['action']->value); @endphp
            <tr>
                <th scope="row" data-label="{{ __('settings.permissions.module') }}" class="px-4 py-3 text-left text-sm font-semibold normal-case tracking-normal text-ink max-sm:border-0 max-sm:bg-transparent max-sm:px-0">{{ $row['module']->label() }}</th>
                @foreach (\App\Enums\PermissionAction::cases() as $action)
                    @php $cell = $cells->get($action->value); @endphp
                    <td data-label="{{ __('permissions.actions.'.$action->value) }}">
                        @if ($cell)
                            @php $value = $posted[$row['module']->value][$action->value] ?? $cell['override']; @endphp
                            <div class="flex min-w-0 flex-col gap-1">
                                <select x-picker name="overrides[{{ $row['module']->value }}][{{ $action->value }}]" class="input override-select mt-0" data-effect="{{ $value }}"
                                        x-data="overrideSelect" x-on:change="paint"
                                        aria-label="{{ $row['module']->label() }} · {{ __('permissions.actions.'.$action->value) }}">
                                    @foreach (['inherit', 'allow', 'deny'] as $option)
                                        <option value="{{ $option }}" @selected($value === $option)>{{ __("settings.override.{$option}") }}</option>
                                    @endforeach
                                </select>
                                <span @class(['text-xs', 'text-success-fg' => $cell['allowed'], 'text-ink-muted' => ! $cell['allowed']])>{{ $cell['label'] }}</span>
                            </div>
                        @else
                            <span class="text-xs text-ink-muted">{{ __('settings.roles.matrix.not_applicable') }}</span>
                        @endif
                    </td>
                @endforeach
            </tr>
        @endforeach
    </tbody>
</table>
@error('overrides')
    <p class="field-error px-4 pb-3 sm:px-5">{{ $message }}</p>
@enderror
