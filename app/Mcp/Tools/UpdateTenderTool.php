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
                'uasg' => ['type' => 'string', 'description' => 'UASG com 6 dígitos.'],
                'session_date' => ['type' => 'string', 'description' => 'Data da sessão, AAAA-MM-DD.'],
                'session_time' => ['type' => 'string', 'description' => 'Hora da sessão, HH:MM.'],
                'object' => ['type' => 'string', 'maxLength' => 2000],
                'portal' => ['type' => 'string', 'maxLength' => 190],
                'clarification' => ['type' => 'string', 'maxLength' => 10000],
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
            'uasg' => ['sometimes', 'required', 'string', 'regex:/^\d{6}$/'],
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
            'items' => $items,
        ];

        app(TenderService::class)->save($tender, $data, $user);

        return ['data' => ['uuid' => $tender->uuid, 'number' => $data['number']], 'rows' => 1];
    }

    public function run(array $args, User $user, Company $company): array
    {
        throw new \LogicException('Ferramenta de escrita: use prepare() e confirm_action.');
    }

    /** Edital da empresa do token; outro retorna "não encontrado". */
    private function findTender(string $uuid): Tender
    {
        return Tender::query()->where('uuid', $uuid)->first()
            ?? throw ValidationException::withMessages(['uuid' => 'Edital não encontrado.']);
    }
}
