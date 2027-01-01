{{-- Uma linha de contato. $index pode ser "__INDEX__" (template do Alpine). --}}
@php
    $prefix = "contacts.{$index}.";
    $err = fn (string $field) => $errors->first($prefix.$field);
@endphp
<li data-contact class="rounded-lg border border-line p-4 has-[:checked]:border-brand-200 has-[:checked]:bg-brand-50/40">
    @if (! empty($contact['uuid']))
        <input type="hidden" name="contacts[{{ $index }}][uuid]" value="{{ $contact['uuid'] }}">
    @endif
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <label class="inline-flex min-h-touch items-center gap-2 text-sm font-semibold text-brand-link lg:min-h-[2.5rem]">
            <input type="radio" name="primary_contact" value="{{ $index }}" class="checkbox rounded-full" @checked($primary) @disabled(! $canSave)>
            <span>{{ __('suppliers.contacts.primary') }}</span>
        </label>
        @if ($canSave)
            <button type="button" x-on:click="remove" class="btn btn-secondary text-danger-fg">{{ __('suppliers.contacts.remove') }}</button>
        @endif
    </div>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach (['name' => 'text', 'phone' => 'tel', 'mobile' => 'tel', 'email' => 'email'] as $field => $type)
            @php $id = "contact-{$index}-{$field}"; $message = $err($field); @endphp
            <div class="min-w-0">
                <label for="{{ $id }}" class="field-label">{{ __('suppliers.contacts.'.$field) }}@if ($field === 'name') <span class="field-required" aria-hidden="true">*</span>@endif</label>
                <input id="{{ $id }}" name="contacts[{{ $index }}][{{ $field }}]" type="{{ $type }}" value="{{ $contact[$field] ?? '' }}" class="input"
                       maxlength="{{ $field === 'name' ? 120 : ($field === 'email' ? 190 : 20) }}"
                       @if ($field === 'name') required autocomplete="off" @endif
                       @if ($field === 'email') autocomplete="off" @endif
                       @disabled(! $canSave)
                       @if ($message) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>
                @if ($message)
                    <p id="{{ $id }}-error" class="field-error">{{ $message }}</p>
                @endif
                @if ($field === 'mobile')
                    @php $whatsappHref = \App\Support\WhatsAppLink::url($contact['mobile'] ?? null, ! empty($contact['mobile_is_whatsapp'])); @endphp
                    <label class="mt-2 inline-flex min-h-touch items-center gap-2 text-sm lg:min-h-[2.5rem]">
                        <input type="checkbox" name="contacts[{{ $index }}][mobile_is_whatsapp]" value="1" class="checkbox" @checked(! empty($contact['mobile_is_whatsapp'])) @disabled(! $canSave)>
                        <span>{{ __('phones.is_whatsapp') }}</span>
                    </label>
                    @if ($whatsappHref)
                        <a href="{{ $whatsappHref }}" target="_blank" rel="noopener noreferrer" class="link mt-1 inline-block text-sm">{{ __('phones.open_whatsapp') }}</a>
                    @endif
                @endif
            </div>
        @endforeach
    </div>
</li>
