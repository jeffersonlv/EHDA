@php
    use App\Models\PublicBody;
    use App\Support\Cnpj;

    $editing = $publicBody->exists;
    $title = ! $editing ? __('public_bodies.new_title') : ($canSave ? __('public_bodies.edit_title') : __('public_bodies.view_title'));
    $complementaryFields = ['cnpj', 'sphere', 'power', 'state', 'city', 'address', 'phone', 'email', 'responsible_name', 'responsible_contact', 'purchase_portal', 'notes'];
    $sphereOptions = collect(PublicBody::SPHERES)->mapWithKeys(fn (string $v) => [$v => __('public_bodies.options.sphere.'.$v)])->all();
    $powerOptions = collect(PublicBody::POWERS)->mapWithKeys(fn (string $v) => [$v => __('public_bodies.options.power.'.$v)])->all();
    $stateOptions = collect(PublicBody::STATES)->mapWithKeys(fn (string $v) => [$v => $v])->all();
@endphp
<x-layouts.app :title="$title">
    <x-page-header help="public_bodies_form" :help-replace="$editing ? ['[nome do órgão]' => $publicBody->name] : []" :title="$title" :subtitle="$editing ? $publicBody->name : __('app.common.required_hint')" />

    @if (! $canSave)
        <p class="alert alert-warn" role="status">{{ __('app.common.read_only') }}</p>
    @endif

    <form method="POST" action="{{ $editing ? route('public-bodies.update', $publicBody) : route('public-bodies.store') }}" class="flex flex-col gap-5" novalidate>
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <section class="card">
            <div class="card-body form-grid">
                <x-form.input name="name" class="span-full" :label="__('public_bodies.fields.name_label')" :value="old('name', $publicBody->name)" required maxlength="190" :disabled="! $canSave" />
            </div>
        </section>

        <details class="card" @if ($errors->hasAny($complementaryFields)) open @endif>
            <summary class="card-body cursor-pointer font-semibold text-ink">
                {{ __('public_bodies.complementary') }}
                <span class="ml-2 text-sm font-normal text-ink-muted">{{ __('public_bodies.complementary_hint') }}</span>
            </summary>
            <div class="card-body form-grid border-t border-line">
                <x-form.input name="cnpj" :label="__('public_bodies.fields.cnpj')" :value="old('cnpj', Cnpj::format($publicBody->cnpj))" maxlength="18" autocomplete="off" inputmode="text" x-cnpj-mask :disabled="! $canSave" :hint="__('public_bodies.cnpj_hint')" />
                <x-form.select name="sphere" :label="__('public_bodies.fields.sphere')" :options="$sphereOptions" :value="old('sphere', $publicBody->sphere)" placeholder="—" :disabled="! $canSave" />
                <x-form.select name="power" :label="__('public_bodies.fields.power')" :options="$powerOptions" :value="old('power', $publicBody->power)" placeholder="—" :disabled="! $canSave" />
                <x-form.select name="state" :label="__('public_bodies.fields.state')" :options="$stateOptions" :value="old('state', $publicBody->state)" placeholder="—" :disabled="! $canSave" />
                <x-form.input name="city" :label="__('public_bodies.fields.city')" :value="old('city', $publicBody->city)" maxlength="120" :disabled="! $canSave" />
                <x-form.input name="address" class="span-full" :label="__('public_bodies.fields.address')" :value="old('address', $publicBody->address)" maxlength="255" :disabled="! $canSave" />
                <x-form.input name="phone" :label="__('public_bodies.fields.phone')" :value="old('phone', $publicBody->phone)" type="tel" maxlength="30" :disabled="! $canSave" />
                <x-form.input name="email" :label="__('public_bodies.fields.email')" :value="old('email', $publicBody->email)" type="email" maxlength="190" :disabled="! $canSave" />
                <x-form.input name="responsible_name" :label="__('public_bodies.fields.responsible_name')" :value="old('responsible_name', $publicBody->responsible_name)" maxlength="120" :disabled="! $canSave" />
                <x-form.input name="responsible_contact" :label="__('public_bodies.fields.responsible_contact')" :value="old('responsible_contact', $publicBody->responsible_contact)" maxlength="120" :disabled="! $canSave" />
                <x-form.input name="purchase_portal" class="span-full" :label="__('public_bodies.fields.purchase_portal')" :value="old('purchase_portal', $publicBody->purchase_portal)" type="url" maxlength="255" :disabled="! $canSave" />
                <x-form.textarea name="notes" class="span-full" :label="__('public_bodies.fields.notes')" :value="old('notes', $publicBody->notes)" :rows="3" maxlength="2000" :disabled="! $canSave" />
            </div>
        </details>

        <x-form-actions>
            <a href="{{ route('public-bodies.index') }}" class="btn btn-secondary">{{ $canSave ? __('app.actions.cancel') : __('app.actions.back') }}</a>
            @if ($canSave)
                <button type="submit" class="btn btn-primary">{{ __('public_bodies.save') }}</button>
            @endif
        </x-form-actions>
    </form>
    @isset($kanbanCards)
        @include('kanban._linked-cards')
    @endisset
</x-layouts.app>
