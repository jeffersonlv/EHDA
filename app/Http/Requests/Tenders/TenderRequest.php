<?php

namespace App\Http\Requests\Tenders;

use App\Enums\Module;
use App\Http\Requests\Concerns\ForgetsInput;
use App\Models\Product;
use App\Models\PublicBody;
use App\Models\Tender;
use App\Services\Permissions\PermissionResolver;
use App\Services\PublicNotices\PublicNoticeImport;
use App\Support\BrazilianNumber;
use App\Support\CompanyClock;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

/**
 * Criar/editar edital com itens (plano 3.3 + resposta P1 do diretor).
 *
 * - Data e hora digitadas no fuso da empresa → session_at UTC (CompanyClock).
 * - P1: sessão no passado é PERMITIDA com confirmação (confirm_past_session) na criação ou
 *   quando o instante muda na edição; manter o valor salvo não pede confirmação. O status
 *   (pending) é decidido pelo TenderStatusUpdater, nunca pelo request.
 * - items.*.uuid: proibido na criação; na edição, só itens DESTE edital.
 * - status, status_pending, created_by, company_id e result* ficam fora das regras.
 * - Regra do M1 (SEC1-01, R-01): sem "Ver" em Órgãos, public_body é descartado de toda a
 *   entrada e a edição mantém o órgão salvo (criar exige escolher, logo exige o Ver); sem
 *   "Ver" em Produtos, items.*.product é descartado e cada item existente mantém o produto
 *   salvo (item novo exige escolher, logo exige o Ver).
 */
class TenderRequest extends FormRequest
{
    use ForgetsInput;

    private ?CarbonImmutable $sessionAt = null;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $data = [];

        if (is_string($this->input('number'))) {
            $data['number'] = (string) preg_replace('/\s+/u', ' ', trim($this->input('number')));
        }

        if (is_string($this->input('uasg'))) {
            $data['uasg'] = trim($this->input('uasg'));
        }

        foreach (['object', 'portal', 'clarification'] as $field) {
            if (is_string($this->input($field))) {
                $data[$field] = trim($this->input($field)) === '' ? null : trim($this->input($field));
            }
        }

        $current = $this->route('tender');

        if (! $this->canSee(Module::PublicBodies)) {
            $this->forgetInput('public_body');

            if ($current instanceof Tender) {
                $data['public_body'] = PublicBody::query()->whereKey($current->public_body_id)->value('uuid');
            }
        }

        $items = $this->input('items');
        $canSeeProducts = $this->canSee(Module::Products);
        $savedProducts = ! $canSeeProducts && $current instanceof Tender
            ? $current->items()->toBase()->join('products', 'products.id', '=', 'tender_items.product_id')
                ->select(['tender_items.uuid as item_uuid', 'products.uuid as product_uuid'])->pluck('product_uuid', 'item_uuid')
            : collect();

        if (is_array($items)) {
            $clean = [];

            foreach ($items as $row) {
                if (is_array($row)) {
                    if (! $canSeeProducts) {
                        unset($row['product']);

                        if (isset($row['uuid']) && is_string($row['uuid']) && $savedProducts->has(trim($row['uuid']))) {
                            $row['product'] = $savedProducts->get(trim($row['uuid']));
                        }
                    }

                    foreach (['uuid', 'unit', 'product', 'number'] as $field) {
                        if (isset($row[$field]) && is_string($row[$field])) {
                            $row[$field] = trim($row[$field]) === '' ? null : trim($row[$field]);
                        }
                    }

                    // M4 (P5): valor de referência unitário; aceita "17,90"; vazio = sem valor.
                    if (isset($row['reference_price']) && is_string($row['reference_price'])) {
                        $row['reference_price'] = trim($row['reference_price']) === '' ? null : BrazilianNumber::parse($row['reference_price']);
                    }

                    // Aceita "12,5" e "2.000,5" (pt-BR) e "12.5".
                    if (isset($row['quantity']) && is_string($row['quantity'])) {
                        $row['quantity'] = BrazilianNumber::parse($row['quantity']);
                    }
                }

                $clean[] = $row;
            }

            $data['items'] = $clean;

            // Importação do PNCP: linhas sem produto ganham o produto criado a partir do item (antes da validação).
            $control = is_string($this->input('pncp_control_number')) ? trim($this->input('pncp_control_number')) : '';

            if ($control !== '' && $this->user() !== null) {
                $data['items'] = app(PublicNoticeImport::class)->resolveProducts($this->user(), $control, $clean);

                // Órgão: sem órgão escolhido, usa o do PNCP (achado pelo CNPJ/nome ou criado, se permitido).
                if (trim((string) $this->input('public_body')) === '') {
                    $body = app(PublicNoticeImport::class)->publicBodyFor($this->user(), $control);

                    if ($body !== null) {
                        $data['public_body'] = $body->uuid;
                    }
                }
            }
        }

        $this->merge($data);
    }

    private function canSee(Module $module): bool
    {
        return app(PermissionResolver::class)->allows($this->user(), $module);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = $this->user()->company_id;
        $current = $this->route('tender');
        $editing = $current instanceof Tender;

        return [
            'public_body' => ['required', 'uuid', Rule::exists('public_bodies', 'uuid')->where('company_id', $companyId)],
            'number' => [
                'required', 'string', 'max:40',
                Rule::unique('tenders', 'number')
                    ->where('company_id', $companyId)
                    ->where('public_body_id', $this->publicBodyId())
                    ->ignore($editing ? $current->getKey() : null),
            ],
            'uasg' => ['nullable', 'string', 'regex:/^\d{6}$/'],
            'pncp_control_number' => ['nullable', 'string', 'max:60'],
            'session_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
            'session_time' => ['required', 'date_format:H:i'],
            'confirm_past_session' => ['nullable', 'boolean'],
            'object' => ['nullable', 'string', 'max:2000'],
            'portal' => ['nullable', 'string', 'max:190'],
            'clarification' => ['nullable', 'string', 'max:10000'],
            'items' => ['required', 'array', 'min:1', 'max:300'],
            'items.*' => ['array:uuid,number,product,quantity,unit,reference_price'],
            'items.*.uuid' => $editing
                ? ['nullable', 'uuid', 'distinct', Rule::exists('tender_items', 'uuid')->where('tender_id', $current->getKey())]
                : ['prohibited'],
            'items.*.number' => ['required', 'integer', 'min:1', 'max:9999', 'distinct'],
            'items.*.product' => ['required', 'uuid', Rule::exists('products', 'uuid')->where('company_id', $companyId)],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:9999999999.999', 'decimal:0,3'],
            'items.*.unit' => ['nullable', 'string', 'max:30'],
            'items.*.reference_price' => ['nullable', 'numeric', 'gt:0', 'max:99999999.99', 'decimal:0,2'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->hasAny(['session_date', 'session_time'])) {
                    return;
                }

                try {
                    $this->sessionAt = CompanyClock::toUtc((string) $this->input('session_date'), (string) $this->input('session_time'), $this->user()->company);
                } catch (ValidationException $e) {
                    $validator->errors()->merge($e->errors());

                    return;
                }

                $current = $this->route('tender');
                $changed = ! $current instanceof Tender || ! $current->session_at->equalTo($this->sessionAt);

                if ($changed && $this->sessionAt->lte(CarbonImmutable::now('UTC')) && ! $this->boolean('confirm_past_session')) {
                    $validator->errors()->add('session_date', __('tenders.validation.past_session'));
                }
            },
            function (Validator $validator) {
                $this->validateUnits($validator);
            },
        ];
    }

    /**
     * Unidade vazia ⇒ a do produto; produto sem unidade e campo vazio ⇒ erro no campo.
     */
    private function validateUnits(Validator $validator): void
    {
        $items = $this->input('items');

        if (! is_array($items)) {
            return;
        }

        $uuids = collect($items)->filter(fn ($row) => is_array($row) && empty($row['unit']) && is_string($row['product'] ?? null))->pluck('product')->unique()->values();

        if ($uuids->isEmpty()) {
            return;
        }

        $units = Product::query()->whereIn('uuid', $uuids->all())->pluck('unit', 'uuid');

        foreach ($items as $i => $row) {
            if (is_array($row) && empty($row['unit']) && is_string($row['product'] ?? null) && $units->has($row['product']) && trim((string) $units->get($row['product'])) === '') {
                $validator->errors()->add("items.{$i}.unit", __('tenders.validation.unit_required'));
            }
        }
    }

    /**
     * Dados para o TenderService (com session_at já em UTC).
     *
     * @return array<string, mixed>
     */
    public function tenderData(): array
    {
        $data = $this->safe()->only(['public_body', 'number', 'uasg', 'object', 'portal', 'clarification', 'items', 'pncp_control_number']);
        $data['session_at'] = $this->sessionAt;
        $data['items'] = array_values($data['items']);

        return $data;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'public_body' => __('validation.attributes.public_body'),
            'number' => __('tenders.fields.number'),
            'uasg' => __('tenders.fields.uasg'),
            'session_date' => __('tenders.fields.session_date'),
            'session_time' => __('tenders.fields.session_time'),
            'object' => __('tenders.fields.object'),
            'portal' => __('tenders.fields.portal'),
            'clarification' => __('tenders.fields.clarification'),
            'items' => __('tenders.fields.items'),
            'items.*.uuid' => __('validation.attributes.item'),
            'items.*.number' => __('tenders.items.number'),
            'items.*.product' => __('tenders.items.product'),
            'items.*.quantity' => __('tenders.items.quantity'),
            'items.*.unit' => __('tenders.items.unit'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $hidden = [];

        if (! $this->canSee(Module::PublicBodies)) {
            $hidden['public_body.required'] = __('tenders.validation.public_body_hidden');
        }

        if (! $this->canSee(Module::Products)) {
            $hidden['items.*.product.required'] = __('tenders.validation.product_hidden');
        }

        return $hidden + [
            'uasg.regex' => __('tenders.validation.uasg_digits'),
            'items.*.quantity.gt' => __('tenders.validation.quantity_positive'),
            'items.*.quantity.numeric' => __('tenders.validation.quantity_positive'),
            'items.required' => __('tenders.validation.items_required'),
            'items.min' => __('tenders.validation.items_required'),
            'items.*.number.distinct' => __('tenders.validation.item_number_distinct'),
        ];
    }

    private function publicBodyId(): ?int
    {
        $uuid = $this->input('public_body');

        if (! is_string($uuid) || $uuid === '') {
            return null;
        }

        return PublicBody::query()->where('uuid', $uuid)->value('id');
    }
}
