<x-layouts.app :title="__('support_tickets.create.title')">
    <x-page-header help="support_tickets_form" :title="__('support_tickets.create.title')" :subtitle="__('support_tickets.create.subtitle')" />

    <form method="POST" action="{{ route('support-tickets.store') }}" class="flex flex-col gap-5" novalidate>
        @csrf
        <section class="card">
            <div class="card-body flex flex-col gap-4">
                <x-form.input name="subject" :label="__('support_tickets.fields.subject')" :hint="__('support_tickets.fields.subject_hint')" :value="old('subject')" required maxlength="150" />
                <x-form.textarea name="body" :label="__('support_tickets.fields.body')" :hint="__('support_tickets.fields.body_hint')" :value="old('body')" required maxlength="5000" rows="7" />
                <x-form.input name="page" :label="__('support_tickets.fields.page')" :hint="__('support_tickets.fields.page_hint')" :value="old('page', $page)" maxlength="255" />
            </div>
        </section>

        <x-form-actions>
            <a href="{{ route('support-tickets.index') }}" class="btn btn-secondary">{{ __('app.actions.cancel') }}</a>
            <button type="submit" class="btn btn-primary">{{ __('support_tickets.create.submit') }}</button>
        </x-form-actions>
    </form>
</x-layouts.app>
