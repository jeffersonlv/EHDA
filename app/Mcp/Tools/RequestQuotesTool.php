<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierContact;
use App\Models\User;
use App\Services\Quotes\QuoteRequestService;
use App\Support\BrazilianNumber;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Pedido de orçamento a um ou mais fornecedores (mesmas regras da tela de orçamentos, sem o vínculo com item
 * de edital). Prévia primeiro; grava só com confirm_action. O serviço revalida tudo na confirmação.
 */
class RequestQuotesTool extends BaseTool implements McpWriteTool
{
    private const MAX_SUPPLIERS = 20;

    public function name(): string
    {
        return 'request_quotes';
    }

    public function description(): string
    {
        return 'Prévia de pedidos de orçamento de um produto a fornecedores. Cada fornecedor precisa de um contato dele (contacts: uuid do fornecedor → uuid do contato). '
            .'Produto e fornecedores pelo uuid cadastrado na empresa. Quantidade com ponto decimal, ex.: "2.500". Não grava: mostre a prévia e, se confirmado, chame confirm_action.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'product' => ['type' => 'string', 'description' => 'uuid do produto.'],
                'reference_quantity' => ['type' => 'string', 'description' => 'Quantidade de referência, ex.: "2.500".'],
                'requested_at' => ['type' => 'string', 'description' => 'Data do pedido, AAAA-MM-DD (não pode ser futura).'],
                'unit' => ['type' => 'string', 'maxLength' => 30, 'description' => 'Opcional; sem valor usa a unidade do produto.'],
                'suppliers' => [
                    'type' => 'array', 'minItems' => 1, 'maxItems' => self::MAX_SUPPLIERS,
                    'items' => ['type' => 'string', 'description' => 'uuid do fornecedor.'],
                ],
                'contacts' => [
                    'type' => 'object',
                    'description' => 'Mapa uuid do fornecedor → uuid do contato dele. Obrigatório para cada fornecedor.',
                    'additionalProperties' => ['type' => 'string'],
                ],
                'target_price' => ['type' => 'string', 'description' => 'Preço desejado, opcional, ex.: "17.90".'],
                'target_lead_time_days' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 3650],
                'target_freight' => ['type' => 'string', 'description' => 'Frete desejado, opcional, ex.: "150.00".'],
            ],
            'required' => ['product', 'reference_quantity', 'requested_at', 'suppliers', 'contacts'],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['quotes.create'];
    }

    public function prepare(array $args, User $user, Company $company): array
    {
        foreach (['reference_quantity', 'target_price', 'target_freight'] as $field) {
            if (is_string($args[$field] ?? null)) {
                $args[$field] = BrazilianNumber::parse($args[$field]);
            }
        }

        $today = $company->today()->toDateString();

        $data = Validator::make($args, [
            'product' => ['required', 'uuid'],
            'requested_at' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.$today],
            'reference_quantity' => ['required', 'numeric', 'gt:0', 'max:9999999999.999', 'decimal:0,3'],
            'unit' => ['nullable', 'string', 'max:30'],
            'target_price' => ['nullable', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'target_lead_time_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'target_freight' => ['nullable', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'suppliers' => ['required', 'array', 'min:1', 'max:'.self::MAX_SUPPLIERS],
            'suppliers.*' => ['uuid', 'distinct'],
            'contacts' => ['required', 'array'],
        ], [
            'requested_at.before_or_equal' => 'A data do pedido não pode ser futura.',
            'reference_quantity.gt' => 'A quantidade precisa ser maior que zero.',
        ])->validate();

        $product = Product::query()->where('uuid', $data['product'])->first()
            ?? throw ValidationException::withMessages(['product' => 'Produto não encontrado nesta empresa.']);

        $suppliers = Supplier::query()->whereIn('uuid', $data['suppliers'])->get()->keyBy('uuid');
        if ($suppliers->count() !== count(array_unique($data['suppliers']))) {
            throw ValidationException::withMessages(['suppliers' => 'Algum fornecedor não foi encontrado nesta empresa.']);
        }
        if ($suppliers->contains(fn (Supplier $supplier) => ! $supplier->active)) {
            throw ValidationException::withMessages(['suppliers' => 'Fornecedor inativo não recebe pedido de orçamento.']);
        }

        $contacts = [];
        foreach ($data['suppliers'] as $uuid) {
            $contactUuid = $args['contacts'][$uuid] ?? null;
            $contact = is_string($contactUuid) ? SupplierContact::query()->where('uuid', $contactUuid)->first() : null;

            if ($contact === null || $contact->supplier_id !== $suppliers[$uuid]->getKey()) {
                throw ValidationException::withMessages(["contacts.{$uuid}" => 'Cada fornecedor precisa de um contato dele.']);
            }

            $contacts[$uuid] = $contactUuid;
        }

        $unit = trim((string) ($data['unit'] ?? ''));

        return [
            'product' => $product->uuid,
            'requested_at' => $data['requested_at'],
            'reference_quantity' => (string) $data['reference_quantity'],
            'unit' => $unit === '' ? null : $unit,
            'suppliers' => array_values($data['suppliers']),
            'contacts' => $contacts,
            'target_price' => isset($data['target_price']) ? (string) $data['target_price'] : null,
            'target_lead_time_days' => isset($args['target_lead_time_days']) ? (int) $args['target_lead_time_days'] : null,
            'target_freight' => isset($data['target_freight']) ? (string) $data['target_freight'] : null,
        ];
    }

    public function execute(array $prepared, User $user, Company $company): array
    {
        $quotes = app(QuoteRequestService::class)->request([
            'product' => $prepared['product'],
            'tender_item' => null,
            'requested_at' => $prepared['requested_at'],
            'reference_quantity' => $prepared['reference_quantity'],
            'unit' => $prepared['unit'],
            'suppliers' => $prepared['suppliers'],
            'contacts' => $prepared['contacts'],
            'target_price' => $prepared['target_price'],
            'target_lead_time_days' => $prepared['target_lead_time_days'],
            'target_freight' => $prepared['target_freight'],
        ], $user);

        return ['data' => ['created' => $quotes->count(), 'numbers' => $quotes->pluck('number')->values()->all()], 'rows' => $quotes->count()];
    }

    public function run(array $args, User $user, Company $company): array
    {
        throw new \LogicException('Ferramenta de escrita: use prepare() e confirm_action.');
    }
}
