<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\Product;
use App\Models\PublicBody;
use App\Models\Tender;
use App\Models\User;
use App\Services\Tenders\TenderService;
use App\Support\CompanyClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Cadastro de edital com itens (A04c fase 2). Mesmas regras da tela: órgão e produtos por UUID na empresa,
 * número único por órgão, sessão no futuro e itens com número distinto. Não há estado de rascunho:
 * o edital entra como os criados na web (decisão do Jef, 10/12/2026).
 */
class CreateTenderTool extends BaseTool implements McpWriteTool
{
    private const MAX_ITEMS = 300;

    public function name(): string
    {
        return 'create_tender';
    }

    public function description(): string
    {
        return 'Prévia de um edital novo com itens. Não grava: mostre a prévia ao usuário e, se ele confirmar, chame confirm_action. '
            .'Datas no fuso da empresa (AAAA-MM-DD e HH:MM). Quantidades com ponto decimal, ex.: "2.500". Produtos pelo uuid cadastrado na empresa (a tela de produtos mostra o uuid; ainda não há ferramenta de listar produtos no MCP).';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'public_body' => ['type' => 'string', 'description' => 'uuid do órgão público, cadastrado na empresa.'],
                'number' => ['type' => 'string', 'maxLength' => 40, 'description' => 'Número do edital, ex.: "PE 045/2026".'],
                'uasg' => ['type' => ['string', 'null'], 'description' => 'UASG com 6 dígitos (opcional).'],
                'session_date' => ['type' => 'string', 'description' => 'Data da sessão, AAAA-MM-DD.'],
                'session_time' => ['type' => 'string', 'description' => 'Hora da sessão, HH:MM.'],
                'object' => ['type' => 'string', 'maxLength' => 2000],
                'portal' => ['type' => 'string', 'maxLength' => 190],
                'clarification' => ['type' => 'string', 'maxLength' => 10000],
                'items' => [
                    'type' => 'array',
                    'minItems' => 1,
                    'maxItems' => self::MAX_ITEMS,
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'number' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 9999],
                            'product' => ['type' => 'string', 'description' => 'uuid do produto cadastrado na empresa.'],
                            'quantity' => ['type' => 'string', 'description' => 'Quantidade, ex.: "2.500".'],
                            'unit' => ['type' => 'string', 'maxLength' => 30, 'description' => 'Opcional; sem valor usa a unidade do produto.'],
                            'reference_price' => ['type' => 'string', 'description' => 'Valor de referência unitário, opcional, ex.: "17.90".'],
                        ],
                        'required' => ['number', 'product', 'quantity'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['public_body', 'number', 'session_date', 'session_time', 'items'],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['tenders.create'];
    }

    public function prepare(array $args, User $user, Company $company): array
    {
        $data = Validator::make($args, [
            'public_body' => ['required', 'uuid'],
            'number' => ['required', 'string', 'max:40'],
            'uasg' => ['nullable', 'string', 'regex:/^\d{6}$/'],
            'session_date' => ['required', 'date_format:Y-m-d'],
            'session_time' => ['required', 'date_format:H:i'],
            'object' => ['nullable', 'string', 'max:2000'],
            'portal' => ['nullable', 'string', 'max:190'],
            'clarification' => ['nullable', 'string', 'max:10000'],
            'items' => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            'items.*.number' => ['required', 'integer', 'min:1', 'max:9999', 'distinct'],
            'items.*.product' => ['required', 'uuid'],
            'items.*.quantity' => ['required', 'string', 'regex:/^\d{1,7}(\.\d{1,3})?$/'],
            'items.*.unit' => ['nullable', 'string', 'max:30'],
            'items.*.reference_price' => ['nullable', 'string', 'regex:/^\d{1,8}(\.\d{1,2})?$/'],
        ])->validate();

        $body = PublicBody::query()->where('uuid', $data['public_body'])->first()
            ?? throw ValidationException::withMessages(['public_body' => 'Órgão não encontrado nesta empresa.']);

        if (Tender::query()->where('number', $data['number'])->where('public_body_id', $body->getKey())->exists()) {
            throw ValidationException::withMessages(['number' => 'Já existe edital com este número neste órgão.']);
        }

        $sessionAt = CompanyClock::toUtc($data['session_date'], $data['session_time'], $company);
        if ($sessionAt->isPast()) {
            throw ValidationException::withMessages(['session_date' => 'A sessão precisa ser no futuro.']);
        }

        $productUuids = collect($data['items'])->pluck('product')->unique()->values();
        $found = Product::query()->whereIn('uuid', $productUuids)->count();
        if ($found !== $productUuids->count()) {
            throw ValidationException::withMessages(['items' => 'Algum produto não foi encontrado nesta empresa.']);
        }

        foreach ($data['items'] as $index => $item) {
            if ((float) $item['quantity'] <= 0) {
                throw ValidationException::withMessages(["items.{$index}.quantity" => 'A quantidade precisa ser maior que zero.']);
            }
        }

        return [
            'public_body' => $body->uuid,
            'number' => trim($data['number']),
            'uasg' => $data['uasg'],
            'session_at' => $sessionAt->toIso8601String(),
            'object' => $this->text($data['object'] ?? null, 2000),
            'portal' => $this->text($data['portal'] ?? null, 190),
            'clarification' => $this->text($data['clarification'] ?? null, 10000),
            'items' => array_values(array_map(fn (array $item) => [
                'number' => (int) $item['number'],
                'product' => $item['product'],
                'quantity' => $item['quantity'],
                'unit' => $this->text($item['unit'] ?? null, 30),
                'reference_price' => isset($item['reference_price']) && $item['reference_price'] !== '' ? $item['reference_price'] : null,
            ], $data['items'])),
        ];
    }

    public function execute(array $prepared, User $user, Company $company): array
    {
        $tender = app(TenderService::class)->save(new Tender, [
            'public_body' => $prepared['public_body'],
            'number' => $prepared['number'],
            'uasg' => $prepared['uasg'],
            'object' => $prepared['object'],
            'portal' => $prepared['portal'],
            'clarification' => $prepared['clarification'],
            'session_at' => CarbonImmutable::parse($prepared['session_at'])->utc(),
            'items' => $prepared['items'],
        ], $user);

        return ['data' => ['uuid' => $tender->uuid, 'number' => $tender->number, 'items' => count($prepared['items'])], 'rows' => 1];
    }

    public function run(array $args, User $user, Company $company): array
    {
        throw new \LogicException('Ferramenta de escrita: use prepare() e confirm_action.');
    }
}
