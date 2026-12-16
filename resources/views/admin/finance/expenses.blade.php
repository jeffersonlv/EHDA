<x-layouts.admin :title="__('finance.expenses.title')">
    <x-page-header help="admin_finance_expenses" :title="__('finance.expenses.title')" :subtitle="__('finance.expenses.subtitle')">
        <x-slot:actions>
            <a href="{{ route('admin.finance.index') }}" class="btn btn-secondary">{{ __('finance.nav.title') }}</a>
        </x-slot:actions>
    </x-page-header>

    <section class="card">
        <div class="card-header"><h2 class="section-title">{{ __('finance.expenses.new') }}</h2></div>
        <form method="POST" action="{{ route('admin.finance.expenses.store') }}" class="form-grid p-4" novalidate>
            @csrf
            <x-form.select name="category" :label="__('finance.expenses.category')" required :options="collect($categories)->mapWithKeys(fn ($c) => [$c => __('finance.categories.'.$c)])->all()" />
            <x-form.input name="description" :label="__('finance.expenses.description')" required maxlength="255" />
            <x-form.input name="amount" :label="__('finance.expenses.amount')" required inputmode="decimal" />
            <x-form.input name="incurred_on" type="date" :label="__('finance.expenses.incurred_on')" required />
            <x-form.select name="recurrence" :label="__('finance.expenses.recurrence')" required :options="collect($recurrences)->mapWithKeys(fn ($r) => [$r => __('finance.recurrences.'.$r)])->all()" value="once" />
            <x-form.input name="recurs_until" type="date" :label="__('finance.expenses.recurs_until')" :hint="__('finance.expenses.recurs_until_hint')" />
            <x-form-actions>
                <button type="submit" class="btn btn-primary">{{ __('finance.expenses.save') }}</button>
            </x-form-actions>
        </form>
    </section>

    <section class="card">
        <div class="card-header"><h2 class="section-title">{{ __('finance.expenses.list') }}</h2></div>
        @if ($expenses->isEmpty())
            <p class="px-4 py-6 text-sm text-ink-muted">{{ __('finance.expenses.empty') }}</p>
        @else
            <table class="rtable">
                <thead>
                    <tr>
                        <th scope="col">{{ __('finance.expenses.incurred_on') }}</th>
                        <th scope="col">{{ __('finance.expenses.category') }}</th>
                        <th scope="col">{{ __('finance.expenses.description') }}</th>
                        <th scope="col">{{ __('finance.expenses.recurrence') }}</th>
                        <th scope="col">{{ __('finance.expenses.amount') }}</th>
                        <th scope="col" class="cell-actions"><span class="sr-only">{{ __('app.actions.row_actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($expenses as $expense)
                        <tr>
                            <td data-label="{{ __('finance.expenses.incurred_on') }}" class="tabular-nums">{{ $expense->incurred_on->format('d/m/Y') }}</td>
                            <td data-label="{{ __('finance.expenses.category') }}">{{ __('finance.categories.'.$expense->category) }}</td>
                            <td data-label="{{ __('finance.expenses.description') }}">{{ $expense->description }}</td>
                            <td data-label="{{ __('finance.expenses.recurrence') }}">{{ __('finance.recurrences.'.$expense->recurrence) }}</td>
                            <td data-label="{{ __('finance.expenses.amount') }}" class="tabular-nums">{{ $expense->adjusts_expense_id ? '− ' : '' }}{{ \App\Support\Finance\Money::brl($expense->amount_cents) }}</td>
                            <td class="cell-actions">
                                @if ($expense->adjusts_expense_id === null)
                                    <x-confirm-form :action="route('admin.finance.expenses.reverse', $expense)" :confirm="__('finance.expenses.confirm_reverse')">
                                        <button type="submit" class="btn btn-secondary">{{ __('finance.expenses.reverse') }}<span class="sr-only"> {{ $expense->description }}</span></button>
                                    </x-confirm-form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div class="px-4 py-3">{{ $expenses->links() }}</div>
        @endif
    </section>
</x-layouts.admin>
