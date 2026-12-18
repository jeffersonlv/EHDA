<?php

namespace App\Mcp\Tools;

use App\Enums\TenderItemResult;
use App\Models\Company;
use App\Models\Tender;
use App\Models\User;
use App\Services\PostSale\TenderResultService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Resultado por item de um edital (M5), mesma regra da tela: só depois da sessão, total adjudicado calculado pelo
 * servidor, campos que não se aplicam são zerados e o status do edital é recalculado. Prévia primeiro.
 */
class InformTenderResultsTool extends BaseTool implements McpWriteTool
{
    private const MAX_ITEMS = 300;

    public function name(): string
    {
        return 'inform_tender_results';
    }

    public function description(): string
    {
        return 'Prévia do resultado por item de um edital, depois da sessão. Cada item: uuid do item, result (pending, won, lost, disqualified, ineligible ou challenged), '
            .'position (colocação, opcional) e awarded_unit_price (preço unitário vencedor, ex.: "17.90", só para won). O total é calculado aqui. '
            .'Não grava: mostre a prévia e, se confirmado, chame confirm_action.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'tender' => ['type' => 'string', 'description' => 'uuid do edital.'],
                'items' => [
                    'type' => 'array', 'minItems' => 1, 'maxItems' => self::MAX_ITEMS,
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'uuid' => ['type' => 'string', 'description' => 'uuid do item do edital.'],
                            'result' => ['type' => 'string', 'enum' => array_map(fn (TenderItemResult $r) => $r->value, TenderItemResult::cases())],
                            'position' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 99],
                            'awarded_unit_price' => ['type' => 'string'],
                        ],
                        'required' => ['uuid', 'result'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['tender', 'items'],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['post_sale.update'];
    }

    public function prepare(array $args, User $user, Company $company): array
    {
        $data = Validator::make($args, [
            'tender' => ['required', 'uuid'],
            'items' => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            'items.*.uuid' => ['required', 'uuid', 'distinct'],
            'items.*.result' => ['required', 'in:'.implode(',', array_map(fn (TenderItemResult $r) => $r->value, TenderItemResult::cases()))],
            'items.*.position' => ['nullable', 'integer', 'min:1', 'max:99'],
            'items.*.awarded_unit_price' => ['nullable', 'string', 'regex:/^\d{1,8}(\.\d{1,2})?$/'],
        ])->validate();

        $tender = $this->tender($data['tender']);

        if (! $tender->sessionPassed(CarbonImmutable::now('UTC'))) {
            throw ValidationException::withMessages(['items' => 'O resultado só pode ser informado depois da sessão.']);
        }

        return [
            'tender' => $tender->uuid,
            'items' => array_values(array_map(fn (array $row) => [
                'uuid' => $row['uuid'],
                'result' => $row['result'],
                'position' => isset($row['position']) ? (int) $row['position'] : null,
                'awarded_unit_price' => $row['awarded_unit_price'] ?? null,
            ], $data['items'])),
        ];
    }

    public function execute(array $prepared, User $user, Company $company): array
    {
        $tender = $this->tender($prepared['tender']);
        $changed = app(TenderResultService::class)->inform($tender, $prepared['items'], $user);

        return ['data' => ['tender' => $tender->uuid, 'items_changed' => $changed], 'rows' => $changed];
    }

    public function run(array $args, User $user, Company $company): array
    {
        throw new \LogicException('Ferramenta de escrita: use prepare() e confirm_action.');
    }

    /** Edital da empresa do token; outro retorna "não encontrado". */
    private function tender(string $uuid): Tender
    {
        return Tender::query()->where('uuid', $uuid)->first()
            ?? throw ValidationException::withMessages(['tender' => 'Edital não encontrado.']);
    }
}
