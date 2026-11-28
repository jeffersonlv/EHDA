@php use App\Enums\Module; @endphp
<x-layouts.app :title="$tender->number.' · '.__('tenders.nav.clarifications')">
    <x-tenders.header :tender="$tender" :company="$company" :informed="$informed" active="clarifications" />

    <section class="card">
        @if ($tender->clarification)
            <div class="card-header">
                <h2 class="section-title">{{ __('tenders.clarifications.title') }}</h2>
                @canModule(Module::Tenders, 'update')
                    <a href="{{ route('tenders.edit', $tender) }}#clarification" class="btn btn-secondary max-sm:w-full">{{ __('tenders.clarifications.edit') }}</a>
                @endcanModule
            </div>
            <div class="card-body">
                <p class="max-w-prose whitespace-pre-line text-sm leading-relaxed" data-clarification>{{ $tender->clarification }}</p>
            </div>
        @else
            <x-empty-state :title="__('tenders.clarifications.empty_title')" :text="__('tenders.clarifications.empty_text')" icon="tenders">
                @canModule(Module::Tenders, 'update')
                    <a href="{{ route('tenders.edit', $tender) }}#clarification" class="btn btn-primary mt-2">{{ __('tenders.clarifications.register') }}</a>
                @endcanModule
            </x-empty-state>
        @endif
    </section>
</x-layouts.app>
