<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\PublicBody;
use App\Models\Tender;
use App\Models\User;
use App\Services\Tenders\TenderService;
use App\Support\CompanyClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Edição do cabeçalho de um edital via MCP (número, UASG, órgão, objeto, portal, esclarecimento e sessão).
 * Os itens não mudam por aqui: são gravados como estão. Mesmas regras do cadastro: número único por órgão,
 * sessão no futuro quando a sessão muda. Prévia primeiro; grava só com confirm_action.
 */
class UpdateTenderTool extends BaseTool implements McpWriteTool
{
    private const TEXT_MAX = ['number' => 40, 'object' => 2000, 'portal' => 190, 'clarification' => 10000];

    private const MAX_ITEMS = 300;

    public function name(): string
    {
        return 'update_tender';
    }

    public function description(): string
    {
        return 'Prévia da alteração do cabeçalho de um edital (pelo uuid de list_tenders). Envie só os campos que mudam. '
            .'Os itens não mudam aqui. Datas no fuso da empresa (AAAA-MM-DD e HH:MM). Não grava: mostre a prévia e, se confirmado, chame confirm_action.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'uuid' => ['type' => 'string', 'description' => 'uuid do edital, como vem em list_tenders.'],
                'public_body' => ['type' => 'string', 'description' => 'uuid do órgão, cadastrado na empresa.'],
                'number' => ['type' => 'string', 'maxLength' => 40],
                'uasg' => ['type' => ['string', 'null'], 'description' => 'UASG com 6 dígitos (opcional).'],
                'session_date' => ['type' => 'string', 'description' => 'Data da sessão, AAAA-MM-DD.'],
                'session_time' => ['type' => 'string', 'description' => 'Hora da sessão, HH:MM.'],
                'object' => ['type' => 'string', 'maxLength' => 2000],
                'portal' => ['type' => 'string', 'maxLength' => 190],
                'clarification' => ['type' => 'string', 'maxLength' => 10000],
                'items' => [
                    'type' => 'array', 'minItems' => 1, 'maxItems' => 300,
                    'description' => 'Lista completa de itens. Com uuid, altera o item existente; sem uuid, cria. Item ausente sai (se não tiver nota, orçamento ou simulação).',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'uuid' => ['type' => 'string'],
                            'number' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 9999],
                            'product' => ['type' => 'string', 'description' => 'uuid do produto.'],
                            'quantity' => ['type' => 'string', 'description' => 'Ex.: "2.500".'],
                            'unit' => ['type' => 'string', 'maxLength' => 30],
                            'reference_price' => ['type' => 'string', 'description' => 'Ex.: "17.90". Opcional.'],
                        ],
                        'required' => ['number', 'product', 'quantity'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['uuid'],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['tenders.update'];
    }

    public function prepare(array $args, User $user, Company $company): array
    {
        $uuid = Validator::make($args, ['uuid' => ['required', 'uuid']])->validate()['uuid'];
        $tender = $this->findTender($uuid);

        $changes = [];
        foreach (['number', 'uasg', 'object', 'portal', 'clarification'] as $field) {
            if (array_key_exists($field, $args)) {
                $value = is_string($args[$field]) ? trim($args[$field]) : null;
                $changes[$field] = $value === '' ? null : $value;
            }
        }

        if (array_key_exists('public_body', $args)) {
            $changes['public_body'] = is_string($args['public_body']) ? $args['public_body'] : null;
        }

        if (array_key_exists('items', $args)) {
            $changes['items'] = $this->itemRows($args['items']);
        }

        $sessionKeys = array_intersect(['session_date', 'session_time'], array_keys($args));
        if ($sessionKeys !== []) {
            $current = $tender->session_at?->setTimezone($company->timezone());
            $date = $args['session_date'] ?? $current?->toDateString();
            $time = $args['session_time'] ?? $current?->format('H:i');
            $changes['session_at'] = CompanyClock::toUtc((string) $date, (string) $time, $company)->toIso8601String();
        }

        if ($changes === []) {
            throw ValidationException::withMessages(['uuid' => 'Informe ao menos um campo para alterar.']);
        }

        $data = Validator::make($changes, [
            'number' => ['sometimes', 'required', 'string', 'max:40'],
            'uasg' => ['sometimes', 'nullable', 'string', 'regex:/^\d{6}$/'],
            'object' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'portal' => ['sometimes', 'nullable', 'string', 'max:190'],
            'clarification' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'public_body' => ['sometimes', 'required', 'uuid'],
            'session_at' => ['sometimes', 'required', 'date'],
        ])->validate();

        $bodyUuid = $data['public_body'] ?? $tender->publicBody?->uuid;
        $body = PublicBody::query()->where('uuid', $bodyUuid)->first()
            ?? throw ValidationException::withMessages(['public_body' => 'Órgão não encontrado nesta empresa.']);

        $number = $data['number'] ?? $tender->number;
        if (Tender::query()->where('number', $number)->where('public_body_id', $body->getKey())->whereKeyNot($tender->getKey())->exists()) {
            throw ValidationException::withMessages(['number' => 'Já existe edital com este número neste órgão.']);
        }

        if (array_key_exists('session_at', $data) && CarbonImmutable::parse($data['session_at'])->isPast()) {
            throw ValidationException::withMessages(['session_date' => 'A sessão precisa ser no futuro.']);
        }

        if (isset($changes['items'])) {
            $data['items'] = $changes['items'];
        }

        return ['uuid' => $tender->uuid, 'changes' => $data];
    }

    public function execute(array $prepared, User $user, Company $company): array
    {
        $tender = $this->findTender($prepared['uuid']);
        $changes = $prepared['changes'];
        $tender->loadMissing(['publicBody', 'items.product']);

        $items = $tender->items->sortBy('number')->values()->map(fn ($item) => [
            'uuid' => $item->uuid,
            'number' => $item->number,
            'product' => $item->product->uuid,
            'quantity' => (string) $item->quantity,
            'unit' => $item->unit,
            'reference_price' => $item->reference_price === null ? null : (string) $item->reference_price,
        ])->all();

        $data = [
            'public_body' => $changes['public_body'] ?? $tender->publicBody->uuid,
            'number' => $changes['number'] ?? $tender->number,
            'uasg' => $changes['uasg'] ?? $tender->uasg,
            'object' => array_key_exists('object', $changes) ? $changes['object'] : $tender->object,
            'portal' => array_key_exists('portal', $changes) ? $changes['portal'] : $tender->portal,
            'clarification' => array_key_exists('clarification', $changes) ? $changes['clarification'] : $tender->clarification,
            'session_at' => isset($changes['session_at']) ? CarbonImmutable::parse($changes['session_at'])->utc() : $tender->session_at,
            'items' => $changes['items'] ?? $items,
        ];

        app(TenderService::class)->save($tender, $data, $user);

        return ['data' => ['uuid' => $tender->uuid, 'number' => $data['number']], 'rows' => 1];
    }

    public function run(array $args, User $user, Company $company): array
    {
        throw new \LogicException('Ferramenta de escrita: use prepare() e confirm_action.');
    }

    /**
     * Itens enviados pelo usuário, no formato do TenderService (uuid opcional; quantidade e preço com ponto).
     *
     * @return list<array<string, mixed>>
     */
    private function itemRows(mixed $items): array
    {
        $rows = Validator::make(['items' => $items], [
            'items' => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            'items.*.uuid' => ['nullable', 'uuid'],
            'items.*.number' => ['required', 'integer', 'min:1', 'max:9999', 'distinct'],
            'items.*.product' => ['required', 'uuid'],
            'items.*.quantity' => ['required', 'string', 'regex:/^\d{1,7}(\.\d{1,3})?$/'],
            'items.*.unit' => ['nullable', 'string', 'max:30'],
            'items.*.reference_price' => ['nullable', 'string', 'regex:/^\d{1,8}(\.\d{1,2})?$/'],
        ])->validate()['items'];

        return array_values(array_map(fn (array $row) => [
            'uuid' => $row['uuid'] ?? null,
            'number' => (int) $row['number'],
            'product' => $row['product'],
            'quantity' => $row['quantity'],
            'unit' => isset($row['unit']) && trim((string) $row['unit']) !== '' ? trim((string) $row['unit']) : null,
            'reference_price' => isset($row['reference_price']) && $row['reference_price'] !== '' ? $row['reference_price'] : null,
        ], $rows));
    }

    /** Edital da empresa do token; outro retorna "não encontrado". */
    private function findTender(string $uuid): Tender
    {
        return Tender::query()->where('uuid', $uuid)->first()
            ?? throw ValidationException::withMessages(['uuid' => 'Edital não encontrado.']);
    }
}
