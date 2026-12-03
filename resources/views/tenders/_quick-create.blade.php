{{-- Cadastro rápido (A01): modais do órgão e do produto. Enviam por fetch para as rotas normais (mesmos Form Requests, policies e auditoria). --}}
@if ($canCreatePublicBody && $canSeePublicBodies)
    <dialog x-ref="bodyDialog" class="modal-dialog" aria-labelledby="quick-body-title" x-on:cancel="cancelled">
        <form method="POST" action="{{ route('public-bodies.store') }}" x-on:submit.prevent="submitBody" novalidate data-quick-form>
            @csrf
            <div class="flex items-start justify-between gap-3 border-b border-line px-4 py-4 sm:px-5">
                <h2 id="quick-body-title" class="section-title">{{ __('tenders.quick.body_title') }}</h2>
                <button type="button" x-on:click="close" class="icon-btn" aria-label="{{ __('app.actions.close') }}"><x-icon name="close" /></button>
            </div>
            <div class="flex flex-col gap-4 px-4 py-4 sm:px-5">
                <p class="alert alert-err" role="alert" data-error-general hidden></p>
                <div>
                    <label for="quick-body-name" class="field-label">{{ __('public_bodies.fields.name_label') }} <span class="field-required" aria-hidden="true">*</span></label>
                    <input id="quick-body-name" name="name" type="text" class="input" required maxlength="190" autocomplete="off">
                    <p class="field-error" data-error-for="name" hidden></p>
                </div>
            </div>
            <div class="flex flex-wrap justify-end gap-2 border-t border-line px-4 py-3 sm:px-5">
                <button type="button" x-on:click="close" class="btn btn-secondary">{{ __('app.actions.cancel') }}</button>
                <button type="submit" class="btn btn-primary">{{ __('public_bodies.save') }}</button>
            </div>
        </form>
    </dialog>
@endif

@if ($canCreateProduct && $canSeeProducts)
    <dialog x-ref="productDialog" class="modal-dialog" aria-labelledby="quick-product-title" x-on:cancel="cancelled">
        <form method="POST" action="{{ route('products.store') }}" x-on:submit.prevent="submitProduct" novalidate data-quick-form data-segment-url="{{ route('segments.store') }}">
            @csrf
            <div class="flex items-start justify-between gap-3 border-b border-line px-4 py-4 sm:px-5">
                <h2 id="quick-product-title" class="section-title">{{ __('tenders.quick.product_title') }}</h2>
                <button type="button" x-on:click="close" class="icon-btn" aria-label="{{ __('app.actions.close') }}"><x-icon name="close" /></button>
            </div>
            <div class="flex flex-col gap-4 px-4 py-4 sm:px-5">
                <p class="alert alert-err" role="alert" data-error-general hidden></p>
                <div>
                    <label for="quick-product-name" class="field-label">{{ __('products.fields.name') }} <span class="field-required" aria-hidden="true">*</span></label>
                    <input id="quick-product-name" name="name" type="text" class="input" required maxlength="190" autocomplete="off">
                    <p class="field-error" data-error-for="name" hidden></p>
                </div>
                <fieldset class="min-w-0">
                    <legend class="field-label">{{ __('products.fields.type') }} <span class="field-required" aria-hidden="true">*</span></legend>
                    <div class="mt-1.5 flex flex-wrap gap-x-5 gap-y-1">
                        @foreach (\App\Enums\ProductType::cases() as $type)
                            <label class="inline-flex min-h-touch items-center gap-2 text-sm lg:min-h-[2.5rem]">
                                <input type="radio" name="type" value="{{ $type->value }}" class="checkbox rounded-full" @checked($loop->first) required>
                                {{ $type->label() }}
                            </label>
                        @endforeach
                    </div>
                    <p class="field-error" data-error-for="type" hidden></p>
                </fieldset>
                <div>
                    <label for="quick-product-segment" class="field-label">{{ __('products.fields.segment') }} <span class="field-required" aria-hidden="true">*</span></label>
                    <select x-picker id="quick-product-segment" name="segment" class="input" required data-segment-select>
                        <option value="">{{ __('products.segments.title') }}</option>
                        @foreach ($segments as $segment)
                            <option value="{{ $segment->uuid }}">{{ $segment->name }}</option>
                        @endforeach
                    </select>
                    <p class="field-error" data-error-for="segment" hidden></p>
                    <p class="mt-1 text-sm"><button type="button" class="link link-touch" x-on:click="toggleSegment" x-bind:aria-expanded="segmentExpanded" aria-controls="quick-segment-box">+ {{ __('tenders.quick.new_segment') }}</button></p>
                    <div id="quick-segment-box" x-ref="segmentBox" hidden class="mt-2 flex flex-col gap-2 rounded-md border border-line p-3 sm:flex-row sm:items-end">
                        <div class="min-w-0 flex-1">
                            <label for="quick-segment-name" class="field-label">{{ __('tenders.quick.segment_name') }}</label>
                            <input id="quick-segment-name" x-ref="segmentName" type="text" class="input" maxlength="80" autocomplete="off" x-on:keydown.enter.prevent="createSegment">
                            <p class="field-error" data-segment-error hidden></p>
                        </div>
                        <button type="button" class="btn btn-secondary" x-on:click="createSegment">{{ __('tenders.quick.create_segment') }}</button>
                    </div>
                </div>
                <div>
                    <label for="quick-product-unit" class="field-label">{{ __('products.fields.unit') }}</label>
                    <input id="quick-product-unit" name="unit" type="text" class="input" maxlength="30" autocomplete="off" placeholder="{{ __('products.fields.unit_placeholder') }}">
                    <p class="field-error" data-error-for="unit" hidden></p>
                </div>
            </div>
            <div class="flex flex-wrap justify-end gap-2 border-t border-line px-4 py-3 sm:px-5">
                <button type="button" x-on:click="close" class="btn btn-secondary">{{ __('app.actions.cancel') }}</button>
                <button type="submit" class="btn btn-primary">{{ __('products.save') }}</button>
            </div>
        </form>
    </dialog>
@endif
